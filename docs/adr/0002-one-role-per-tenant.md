# ADR-0002: Satu Role per User per Tenant (revisi 2)

- **Status**: Accepted (revisi 2)
- **Terkait**: FR-21, BR-167, Section 8 (role authority matrix) MRD v9.5
- **Sumber**: Rekonstruksi dari `docs/design/DESIGN_HISTORY.md` §6, diratifikasi user (28 Agustus 2026)

> **Catatan penamaan:** `docs/INDEX.md` sebelumnya merujuk berkas ini sebagai
> `0002-multiple-roles-per-tenant.md`. Nama itu mencerminkan **revisi 1** dari
> keputusan ini (lihat riwayat di bawah), yang sudah dibalik. Nama berkas ini
> mengikuti keputusan final (revisi 2); `docs/INDEX.md` diperbarui agar menunjuk
> ke sini.

## Context

MRD v9.5 FR-21 tahap 2 dan `docs/prd/10-multi-tenant-user-akses.md` menulis
"satu baris per pasangan pengguna–tenant–role" — kalimat yang tidak secara
eksplisit melarang lebih dari satu baris untuk pasangan user+tenant yang sama.
Kardinalitas ini perlu diputuskan eksplisit karena menentukan constraint skema
`user_tenant_roles` dan bentuk `AbilityResolver`.

## Decision

**Satu user hanya boleh punya satu role per tenant**: `UNIQUE(user_id, tenant_id)`
pada tabel `user_tenant_roles`. Seluruh ability pengguna untuk tenant tersebut
diturunkan dari role tunggal itu — tidak ada union dari beberapa role.

### Riwayat revisi

Keputusan ini sempat dibalik sekali, dicatat di sini alih-alih ditimpa diam-diam:

- **Revisi 1**: mengizinkan banyak role per pasangan user–tenant, dengan ability
  hasil union dari seluruh role tersebut. Sempat di-freeze dalam bentuk ini.
- **Revisi 2 (berlaku)**: user membalik keputusan ini melalui jawaban "satu"
  pada pertanyaan terbuka Q-01 (lihat `docs/decisions-resolved.md`). Alasan:
  MRD Section 8 menulis "Cabut satu role → akses pengguna ke tenant tersebut
  hilang" — kalimat ini hanya benar secara harfiah bila satu tenant = satu role.
  Di bawah model union (revisi 1), kalimat itu salah, karena mencabut satu role
  dari beberapa yang dimiliki tidak menghilangkan akses, hanya mengurangi
  sebagian ability.

## Consequences

- Skema: `user_tenant_roles` punya `UNIQUE(user_id, tenant_id)`. Tidak ada tabel
  pivot many-to-many untuk role dalam satu tenant.
- `AbilityResolver` dijaga sebagai **satu titik komputasi ability**, justru
  supaya keputusan ini bisa dibalik lagi kelak tanpa menyentuh call site lain
  (lihat [ADR-0003](0003-laravel-native-tenant-rbac.md)).
- **Biaya yang diverifikasi (Diputuskan 28 Agustus 2026):** seseorang yang perlu
  mencatat aset sekaligus mengaudit (dua fungsi berbeda) tidak bisa jadi satu
  akun dengan dua role pada tenant yang sama. Diputuskan eksplisit: **dua akun
  terpisah** untuk orang yang sama — satu akun per fungsi, masing-masing
  membawa satu role. Bukan role gabungan baru (FR-21 membatasi role pada 7
  yang sudah ada — penambahan role baru di luar lingkup), dan bukan pula
  pelonggaran `UNIQUE(user_id, tenant_id)`. Menutup item C, Unresolved,
  `docs/design/DESIGN_HISTORY.md` §8 dan C4, `docs/CONTEXT_VALIDATION_CONFLICTS.md`.
  Opsi pelonggaran constraint (union-of-abilities, revisi 1) dipertimbangkan
  ulang secara eksplisit dan **ditolak** — lihat §Do not reopen.

## Do not reopen

Keputusan ini sudah dibalik sekali (revisi 1 → revisi 2) secara eksplisit oleh
user. Posisi ketiga akan menelan biaya lebih besar daripada manfaatnya kecuali
ada requirement baru yang secara langsung bertentangan — dan itu wajib
dilaporkan sebagai konflik, bukan diputuskan ulang secara sepihak.

**Dipertimbangkan ulang, dan ditolak lagi (28 Agustus 2026):** saat menutup
biaya "satu orang dua fungsi" di atas, opsi membuka kembali revisi 1
(union-of-abilities, 1 akun 2 role) ditawarkan eksplisit ke user beserta
overview biaya/manfaatnya. User memilih **dua akun terpisah** — revisi 2 (satu
role per tenant) tetap berlaku. Dicatat di sini sebagai bukti klausul "do not
reopen" ini sungguh diuji, bukan cuma diasumsikan.

## Referensi

- `docs/design/DESIGN_HISTORY.md` §6 (ADR-002), §8 item C, §11
- PRD: [docs/prd/10-multi-tenant-user-akses.md](../prd/10-multi-tenant-user-akses.md)
- [ADR-0003](0003-laravel-native-tenant-rbac.md) — `AbilityResolver` dan lapisan Gate/Policy
