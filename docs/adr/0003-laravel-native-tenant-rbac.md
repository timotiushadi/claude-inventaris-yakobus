# ADR-0003: Laravel-Native Tenant-Aware RBAC (revisi 2)

- **Status**: Accepted (revisi 2)
- **Terkait**: [ADR-0001](0001-single-database-tenant-isolation.md), [ADR-0002](0002-one-role-per-tenant.md), BR-152, BR-167, UIB §7 (matriks akses ✓/L/—), SCR-M04, [ADR-0013](0013-akses-vendor.md) (Vendor bukan subjek Gate/Policy: akses Portal Vendor lewat sesi kerja bertoken dan middleware sesi kerja, bukan kapabilitas; ADR ini tidak berubah)
- **Sumber**: Rekonstruksi dari `docs/design/DESIGN_HISTORY.md` §6, diratifikasi user (28 Agustus 2026)

## Context

Dengan isolasi tenant sebagai query scope ([ADR-0001](0001-single-database-tenant-isolation.md))
dan satu role per user per tenant ([ADR-0002](0002-one-role-per-tenant.md)), sistem
butuh mekanisme otorisasi yang: (1) sadar tenant aktif per-request, (2) mendukung
matriks akses tiga-nilai UIB (✓ render+mutasi / L render-saja / — tidak dirender),
dan (3) membedakan kegagalan wewenang (item tidak pernah dirender) dari kegagalan
aturan bisnis (item dirender nonaktif dengan alasan, S-01/ST-P4).

Package permission pihak ketiga (`spatie/laravel-permission`) dipertimbangkan dan
ditolak — lihat Consequences.

## Decision

**Tidak memakai package permission pihak ketiga.** RBAC dibangun native di atas
skema dan komponen berikut:

```
user_tenant_roles → role → role_permissions → permissions
  → AbilityResolver → Gate/Policy · MenuBuilder · Inertia abilities
```

- **Session hanya menyimpan `active_tenant_id`.** Role dan ability **tidak**
  disimpan di session — dihitung ulang setiap request oleh `AbilityResolver`
  dari `user_tenant_roles` + tenant aktif. Konsekuensinya: pencabutan role
  berlaku **seketika**, tidak menunggu re-login atau expiry session.
- **Ability adalah domain capability**, bukan screen ID — contoh: `asset.view`,
  `audit.execute`, `po.upload-signed`. Perkiraan awal ~30 ability, bukan ratusan;
  tidak dipetakan satu-satu ke SCR-*.
- **Dua lapis otorisasi:**
    1. **Ability** — cek kepemilikan capability lewat role (lapis pertama, cukup
       untuk sebagian besar kasus).
    2. **Gate/Policy** — untuk aturan yang bergantung tenant atau state objek,
       yang tidak bisa dijawab oleh ability saja. Contoh yang butuh ini: BR-152
       (Master Mitra hanya bisa dikelola Admin tenant SY) — `master.manage` saja
       tidak cukup, perlu Policy yang juga mengecek tenant aktif = SY.
- **Matriks akses tiga-nilai** (UIB §7) dipetakan langsung ke perilaku:
  **✓** = screen + aksi mutasi dirender · **L** = screen dirender, aksi mutasi
  tidak dirender · **—** = screen dan entri menu tidak dirender sama sekali,
  akses URL langsung berakhir 403 (SCR-A06).
- **`MenuBuilder`** menyusun navigasi di server side; item yang tidak berwenang
  **tidak pernah dikirim ke client** — bukan dikirim lalu disembunyikan CSS.
  Middleware route `can:` menegakkan independen dari menu, sehingga akses URL
  langsung tetap tertutup meski suatu item tidak tampil di menu.
- **Kegagalan wewenang ≠ kegagalan aturan bisnis.** Kegagalan wewenang: kontrol
  tidak pernah dirender. Kegagalan aturan bisnis: kontrol dirender **nonaktif
  disertai alasan** yang dinyatakan (S-01, ST-P4). Dua state UI yang berbeda,
  tidak boleh disatukan.
- **`user_tenant_role_events` append-only** (event: granted / revoked /
  reactivated / role_changed). Re-grant terhadap user yang pernah dicabut
  aksesnya me-reaktivasi baris current-state, bukan menimpanya — kalau ditimpa,
  riwayat yang dibutuhkan SCR-M04 (Log Perubahan Hak Akses) hilang.

## Consequences

### Yang ditolak, dan alasannya

| Ditolak                      | Alasan                                                                                                                                                                                                                   |
| ---------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `spatie/laravel-permission`  | Membawa kosakata kedua di atas ground yang sudah didefinisikan dokumen requirement sendiri; model team-scope package ini fit lebih longgar dibanding `user_tenant_roles` yang sudah dirancang match dengan FR-21/BR-167. |
| `stancl/tenancy`             | Membawa seluruh model tenancy (termasuk opsi multi-DB); yang dibutuhkan sistem ini hanya query scope — lihat [ADR-0001](0001-single-database-tenant-isolation.md).                                                       |
| Breeze / Jetstream / Fortify | Semuanya membawa alur registrasi publik, yang dilarang FR-21 (akun hanya dibuat Admin).                                                                                                                                  |

### Implikasi implementasi

- `AbilityResolver` adalah satu-satunya titik komputasi ability — dipertahankan
  agar keputusan [ADR-0002](0002-one-role-per-tenant.md) (satu role per tenant)
  bisa dibalik kelak tanpa menyentuh call site lain.
- Tidak ada state ability/role di client (Redux/Zustand/dsb.) — abilities,
  menu, dan tenant aktif dikirim ulang dari server setiap kunjungan halaman
  lewat Inertia props.
- Setiap tabel data induk yang butuh wewenang tulis eksplisit (bekas cakupan
  BR-179, lihat [ADR-0001](0001-single-database-tenant-isolation.md) §Consequences)
  ditegakkan lewat Ability + Gate/Policy yang sama, bukan mekanisme terpisah.

## Klarifikasi 9 September 2026 (checkpoint 2.4)

Tiga hal yang tidak dijawab ADR ini, diputuskan pemilik proyek saat implementasi
2.4. Keputusan di bawah **melengkapi**, tidak menggantikan, bagian Decision.

### Memoisasi selama satu request diizinkan

Larangan "role dan ability tidak disimpan di session" tetap berlaku penuh. Yang
diizinkan adalah memoisasi hasil `AbilityResolver` **selama satu request**, lewat
binding `scoped` seperti `TenantContext`. Request berikutnya tetap menghitung
ulang dari database, sehingga pencabutan tetap berlaku seketika — yang justru
menjadi alasan larangan session tadi.

Konsekuensinya satu: setiap perubahan `user_tenant_roles` di dalam request yang
sama wajib membuang memo. `TenantRoleAssignment` memanggil
`AbilityResolver::flush()` sendiri; penulis lain ke tabel itu harus melakukan
hal yang sama.

### Ability disambungkan ke Gate lewat `Gate::after`

`Gate::before` tidak dipakai: nilainya menang atas Policy, sehingga Policy
pembatas seperti BR-152 tidak akan pernah dipanggil. `Gate::define` per kode juga
tidak, karena daftar kode hidup di tabel `permissions` dan tidak perlu dibaca
setiap request hanya untuk mendaftarkan gate.

Urutan yang berlaku: **bila ada Policy untuk objek yang diperiksa, Policy yang
memutuskan; bila tidak ada, kepemilikan kapabilitas yang memutuskan.**

Karena Policy memutuskan lebih dulu, **setiap Policy wajib memeriksa sendiri
kepemilikan kapabilitasnya** lalu menambahkan batasannya. Policy yang hanya
memeriksa tenant akan memberi akses kepada role yang sebenarnya tidak memegang
kapabilitas itu.

### `MenuBuilder` lahir di checkpoint 2.9, bukan 2.4

Rantai di bagian Decision tetap berlaku sebagai bentuk akhir. Yang ditetapkan di
sini hanya kapan bagian `MenuBuilder`-nya dibangun: di **2.9 Application Shell**,
saat route dan layarnya sudah ada. Penegak wewenangnya sendiri — `Gate` dan
middleware `can:` — sudah berdiri sejak 2.4 dan tidak bergantung pada menu.

## Klarifikasi 16 September 2026 (sebelum sesi 8 audit UI Blueprint)

Tiga hal diputuskan pemilik proyek saat audit UI Blueprint. Keputusan di bawah
**melengkapi dan memperjelas**, tidak menggantikan, bagian Decision. Bunyi
lengkapnya ada di `docs/prd/10-multi-tenant-user-akses.md` dan
`docs/design/AUDIT_UIB.md` §8.

### Layar pemegang riwayat hak akses adalah Detail Pengguna

Bagian Decision menyebut riwayat `user_tenant_role_events` dibutuhkan "SCR-M04
(Log Perubahan Hak Akses)". Nomor dan nama itu tidak cocok dengan UI Blueprint:
di sana layar tersebut adalah **Detail Pengguna**, dibuka dengan klik baris di
Daftar Pengguna, sedangkan layar keempat Grup Pengguna & Akses adalah
Pencabutan Akses.
Yang berlaku: riwayat hak akses dipegang **satu layar, Detail Pengguna**. Isi
keputusannya tidak berubah — riwayat tetap append-only di tabel terpisah.
Keempat peristiwa diberi label antarmuka: diberikan, dicabut, diaktifkan
kembali, diganti. (Keputusan H-43 — nomor dan nama layar riwayat hak akses;
menjawab temuan U-72.)

### Kapabilitas lihat per modul menjadi sumber nilai `L` dan `—`

Bagian Decision memetakan matriks tiga-nilai ke perilaku, tetapi matriks
kewenangan PRD-10 semula hanya memuat tindakan, dan contoh `asset.view` tidak
pernah dibuat. Yang berlaku: setiap modul punya **satu kapabilitas lihat**
(lima belas baris `*.view` di PRD-10). Layar baca dirender bila role memegang
kapabilitas lihat modulnya; layar tindakan dirender bila role memegang
kapabilitas tindakannya; tombol disaring per kapabilitas tindakan. Prinsip
"kapabilitas, bukan ID layar" tetap utuh — satu kapabilitas lihat membuka
beberapa layar sekaligus. `MenuBuilder` (checkpoint 2.9) membaca kapabilitas
ini dan tidak merender simpul yang layarnya belum dibangun. (Keputusan G-9 —
kapabilitas lihat per modul; menjawab temuan U-89.)

### Kelola pengguna & role diperiksa terhadap tenant sasaran

Bagian Decision menyatakan ability dihitung dari `user_tenant_roles` ditambah
**tenant aktif**. Untuk satu kapabilitas, `user-role.manage`, pemeriksaannya
dilakukan terhadap **tenant sasaran**: Admin boleh memberi, mencabut, atau
mengganti role di tenant mana pun **tempat ia sendiri memegang role Admin**,
tanpa memindah tenant aktif. Menonaktifkan akun hanya boleh bila ia memegang
role Admin di seluruh tenant pengguna tersebut. Daftar Pengguna menampilkan
seluruh akun; baris role hanya terlihat untuk tenant tempat Admin itu juga
Admin. (Keputusan H-46 — Admin memberi role di tenant lain; menjawab temuan
U-75 dan U-76.)

Ini klarifikasi, bukan pembalikan, karena:

- hak tetap lahir **hanya** dari baris `user_tenant_roles` eksplisit (BR-167) —
  Admin tanpa baris role Admin di tenant sasaran tidak dapat menyentuhnya, jadi
  tidak ada kewenangan yang lahir dari hierarki atau dari tenant lain;
- `AbilityResolver` tetap satu-satunya titik komputasi; yang berubah hanya
  tenant yang diberikan kepadanya pada pemeriksaan ini;
- tabel `user_tenant_roles` sejak awal tidak memakai scope tenant aktif
  (`BelongsToTenant` sengaja tidak dipasang), sehingga penulisan ke tenant
  sasaran tidak melewati jalur yang dilarang ADR-0001.

Pelonggaran terhadap bunyi MRD BR-167 ("seluruh query di-scope ke tenant
aktif") dicatat sebagai catatan perubahan di PRD-10. Pilihan yang lebih longgar
— Admin tenant mana pun ke tenant mana pun, atau Admin Paroki ke semua tenant
tanpa baris role di sana — **akan membalik** prinsip BR-167 dan tidak dipilih;
bila kelak dibutuhkan, wajib ADR baru.

---

## Referensi

- `docs/design/DESIGN_HISTORY.md` §6 (ADR-003), §7
- UIB §7 — matriks akses role
- [ADR-0001](0001-single-database-tenant-isolation.md), [ADR-0002](0002-one-role-per-tenant.md)
