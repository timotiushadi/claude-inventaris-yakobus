# ADR-0004: Fixture Provider Boundary

- **Status**: Accepted
- **Terkait**: SCR-B01 Dashboard, SCR-B02 Tugas Saya, FR-18
- **Sumber**: Rekonstruksi dari `docs/design/DESIGN_HISTORY.md` §6, diratifikasi user (28 Agustus 2026)

## Context

Phase 2 (Group A+B) membangun Dashboard (SCR-B01) dan Tugas Saya (SCR-B02) sebelum
tabel domain Group C (aset, transaksi, PO, dst.) ada. Dashboard dan Tugas Saya
butuh data untuk dirender, tapi sumber data sesungguhnya belum tersedia di fase
ini. Dibutuhkan batas eksplisit yang memisahkan komponen React dari sumber data
sebenarnya, agar Group C bisa dibangun belakangan tanpa mengubah kontrak yang
sudah dipakai frontend.

## Decision

Dua interface: **`DashboardDataProvider`** dan **`TaskProvider`**. Untuk Phase 2,
keduanya diimplementasikan sebagai **fixture provider**. Implementasi **domain**
(membaca dari tabel Group C sesungguhnya) ditulis saat tabel-tabel itu ada.
**React tidak pernah tahu — dan tidak perlu tahu — implementasi mana yang
sedang aktif**; kontrak interface yang dilihatnya identik.

- **Pemilihan provider** lewat env var **`DASHBOARD_DATA_SOURCE`** dan
  **`TASK_DATA_SOURCE`** (nilai: `fixture` | `domain`) — **bukan** `APP_ENV`.
  Environment (local/staging/production) dan sumber data adalah dua concern
  terpisah; produksi bisa saja perlu berjalan dengan fixture untuk demo, dan
  local bisa saja perlu berjalan dengan domain provider untuk uji integrasi.
- **Fail closed, bukan fail silent:**
    - Env var kosong/tidak diset → **throw**.
    - Nilai tidak dikenal (bukan `fixture`/`domain`) → **throw**.
    - `domain` dipilih padahal implementasi domain provider belum ada (Group C
      belum dibangun) → **throw**, dengan pesan yang menyebutkan alasannya.
    - Tidak ada fallback diam-diam ke fixture atau ke provider kosong dalam
      kondisi manapun.
- **Tidak ada stub class.** Provider kosong yang mengembalikan nol/array kosong
  ditolak sebagai pola — ini gagal _diam-diam_ (dashboard tampak "benar" tapi
  kosong), yang dinilai lebih berbahaya daripada aplikasi yang gagal keras dan
  jelas alasannya.
- **Lokasi fixture:** `database/fixtures/`, **terindeks per tenant** — supaya
  test isolasi tenant (lihat [ADR-0001](0001-single-database-tenant-isolation.md))
  sudah bermakna sejak Phase 2, bukan menunggu Group C.
- **Penanda visual:** saat `*_DATA_SOURCE=fixture`, tampil banner yang menandai
  data sebagai data pengembangan — agar fixture tidak pernah disalahartikan
  sebagai data produksi sungguhan oleh siapa pun yang melihat layar.
- **Guard terhadap fixture permanen:** ada test yang meng-assert bahwa
  konfigurasi production resolve ke domain provider. Test ini **gagal by
  design** sampai penukaran fixture→domain benar-benar terjadi — mencegah
  fixture diam-diam menjadi permanen karena "sudah jalan, tidak diganti".

## Consequences

- Kontrak `DashboardDataProvider`/`TaskProvider` menjadi **API tetap** untuk
  komponen dashboard React — perubahan bentuk data harus lewat perubahan
  interface yang disengaja, bukan lewat penyesuaian diam-diam di komponen.
- Endpoint terpisah seperti `DashboardBlockController` +
  `GET /dashboard/blocks/{key}` **ditolak** — Inertia deferred props sudah
  memenuhi kebutuhan pemuatan blok independen; endpoint baru hanya ditambahkan
  bila muncul limitasi konkret yang tidak bisa dijawab deferred props.
- `DomainDashboardProvider` sebagai stub sementara (mengembalikan data kosong
  agar "lolos" sebelum Group C ada) **ditolak** — ditahan sampai implementasi
  sungguhan, sesuai aturan fail-closed di atas.
- Beban operasional baru: dua env var wajib diset benar di setiap environment
  (`DASHBOARD_DATA_SOURCE`, `TASK_DATA_SOURCE`) — kesalahan konfigurasi akan
  throw saat boot/request, bukan menghasilkan dashboard kosong yang membingungkan.

## Referensi

- `docs/design/DESIGN_HISTORY.md` §6 (ADR-004), §7
- SCR-B01, SCR-B02 — `docs/prd/11-dashboard-laporan.md`
