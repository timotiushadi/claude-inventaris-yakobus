# Pemetaan Blok Dashboard (SCR-B01) per Role

**Status:** Ratified — keputusan eksplisit user (28 Agustus 2026).
**Menggantikan:** status "inferensi tak bersumber" yang diakui sendiri di
`docs/design/DESIGN_HISTORY.md` §8 item A ("Dashboard block visibility per role
is _inferred_ … Not written anywhere as such") — lihat C7/C8 di
`docs/CONTEXT_VALIDATION_CONFLICTS.md`.

> **Sifat dokumen ini:** ini adalah **keputusan produk turunan**, bukan requirement
> asli MRD/UIB. UIB §7 hanya menyatakan SCR-B01 bernilai ✓ untuk seluruh role;
> FR-18 mendaftar isi dashboard tanpa atribusi role. Pemetaan konkret di bawah
> — blok mana untuk role mana — **tidak ada di MRD maupun UIB**, dan diputuskan
> di sini secara eksplisit alih-alih dibiarkan sebagai inferensi diam-diam.
> Bila requirement lain di masa depan secara eksplisit mengatur ini, requirement
> itu yang berlaku — laporkan sebagai konflik, jangan menimpa diam-diam.

Prinsip struktur (dari `DESIGN_HISTORY.md` §5, "Dashboard hierarchy refactor"):
tiga level visual per role — **Level 1** perlu tindakan/perhatian segera,
**Level 2** monitoring operasional, **Level 3** statistik tenang/referensi.
Urutan item di dalam Level 1 memakai **priority → due date/age → stable ID
tie-break** — bukan urutan kategori tugas tetap (itu pernah diusulkan lalu
ditarik sebagai aturan bisnis tak bersumber, `DESIGN_HISTORY.md` §7).

## Inventaris — action-first

_Sumber: `DESIGN_HISTORY.md` §5, tidak diubah di sini._

- **Level 1 — Butuh Tindakan:** top 3 dari antrian campuran (Temuan Audit,
  peminjaman jatuh tempo, usulan vendor, PO, draft aset) sebagai baris aksi
  penuh-lebar, diikuti "Lihat semua N pekerjaan".
- **Level 2 — Monitoring operasional:** blok FR-18 yang relevan dengan wewenang
  operasional Inventaris — PO aktif per status, progres Stock Opname berjalan,
  tenggat Item Anak Tipe A, daftar aset dipinjamkan.
- **Level 3 — Statistik:** strip empat-sel yang tenang (jumlah aset per
  kategori/ruangan, distribusi status, aset baru per bulan).

## Bendahara — financial-first

_Sumber: `DESIGN_HISTORY.md` §5, tidak diubah di sini._

- **Level 1:** akuisisi dan nilai buku berdampingan (total nilai perolehan vs
  nilai buku).
- **Level 2:** dua jalur penyusutan — pembukuan (residual Rp 1) dan pajak
  (residual Rp 0) — **tidak pernah dijumlahkan menjadi satu angka** — plus
  ringkasan pengeluaran pemeliharaan.
- **Level 3:** pintasan ke laporan (FR-19).

## Auditor — audit-first

_Sumber: `DESIGN_HISTORY.md` §5, tidak diubah di sini._

- **Level 1:** sesi audit tertunda (suspended), bila ada, sebagai satu baris
  aksi.
- **Level 2:** progres periode Stock Opname berjalan, daftar ruangan belum
  dimulai.
- Detail pengecualian scan dipindah ke layar sesi audit — tidak muncul di
  dashboard.

## Romo — signing-first _(baru, ratified 28 Agustus 2026)_

Wewenang Romo di matriks kewenangan (`docs/prd/10-multi-tenant-user-akses.md`)
murni tanda tangan: TTD BA Hibah Antar Tenant, TTD PO (fisik), TTD BA Rekap
Audit, TTD BA Penghapusan — plus Lihat Dashboard/Export Laporan seperti semua
role. Tidak ada wewenang operasional lain.

- **Level 1 — Perlu Tanda Tangan:** daftar dokumen yang menunggu TTD-nya,
  digabung dari keempat sumber di atas (PO fisik menunggu TTD, draft BA Hibah
  Antar Tenant, draft BA Rekap Audit per periode, draft BA Penghapusan) sebagai
  satu antrian, urutan priority → due date/age → stable ID — pola yang sama
  dengan Level 1 Inventaris, disaring ke wewenang tanda tangan Romo saja.
- **Level 2 — Ringkasan tingkat tinggi:** total nilai aset (perolehan vs buku)
  dan distribusi status, tanpa detail operasional (tanpa antrian PO/vendor/
  pemeliharaan yang bukan wewenangnya).
- Tidak ada Level 3 terpisah — Level 2 di sini sudah berperan sebagai ringkasan
  akhir.

## Sekretariat — informational-first _(baru, ratified 28 Agustus 2026)_

Sekretariat **tidak punya satu pun baris wewenang operasional** di matriks
kewenangan — hanya Lihat Dashboard dan Export Laporan, sama seperti semua role.

- **Level 1 — Notifikasi:** notifikasi terbaru dalam bentuk ringkas, dengan
  tautan ke Pusat Notifikasi penuh (SCR-N03). Tidak ada antrian aksi — tidak
  ada tindakan yang bisa dia lakukan langsung dari dashboard.
- **Level 2 — Statistik referensi:** strip kuantitatif (jumlah aset per
  kategori/ruangan, total nilai) untuk kebutuhan pencarian/rujukan cepat saat
  menjawab pertanyaan, tanpa detail operasional.

## Admin — sama seperti Inventaris _(baru, ratified 28 Agustus 2026)_

Wewenang Admin adalah superset dari hampir seluruh role lain (semua operasional
Inventaris + kelola user/role + kelola master lain), kecuali TTD fisik. FR-18
tidak mendefinisikan blok statistik khusus Admin — tidak ada item dashboard
yang eksklusif miliknya di luar yang sudah dipunyai Inventaris.

- **Struktur identik dengan komposisi Inventaris** (Level 1 Butuh Tindakan top
  3 + "Lihat semua N pekerjaan", Level 2 monitoring operasional, Level 3 strip
  statistik) — lihat §Inventaris di atas, tidak diulang di sini.
- Aktivitas administratif (kelola user/role, kelola master lain) **tidak**
  masuk blok dashboard SCR-B01 — itu menu/layar tersendiri (Group M dst.), di
  luar cakupan FR-18.

## Sarpras — action-first, disaring wewenang _(baru, ratified 28 Agustus 2026)_

Wewenang Sarpras di matriks kewenangan (`docs/prd/10-multi-tenant-user-akses.md`):
input & edit aset, input massal/draft, kelola karakteristik ruangan, kelola
Item Anak, pemindahan aset, catat peminjaman, TTD BA Hibah Antar Tenant, catat
pemeliharaan, buat PO, TTD PO (fisik), ubah status di luar audit, TTD BA
Penghapusan, penggantian aset, scan QR. **Tidak** punya: wewenang audit
(Jalankan sesi audit, TTD BA Rekap Audit, ubah status saat audit), Daftar
Tindak Lanjut, dan Catat penghapusan (BA draft) — ketiganya khusus Inventaris/
Auditor.

- **Level 1 — Butuh Tindakan:** antrian aksi disaring ke wewenang Sarpras saja
  — PO menunggu TTD-nya, pemeliharaan bulan berjalan/rekomendasi PO
  rutin/pengingat lewat tenggat, tenggat Item Anak Tipe A, peminjaman jatuh
  tempo. **Tidak** menampilkan: Temuan Audit, Daftar Tindak Lanjut vendor —
  keduanya bukan wewenangnya, sama sekali tidak dirender (bukan dirender lalu
  disembunyikan), mengikuti pola matriks ✓/L/— ([ADR-0003](../adr/0003-laravel-native-tenant-rbac.md)).
  Urutan sama dengan role lain: priority → due date/age → stable ID tie-break.
- **Level 2 — Monitoring operasional:** PO aktif per status, progres
  pemeliharaan berjalan.
- **Level 3 — Statistik:** strip tenang berfokus ruangan/kategori (jumlah aset
  per ruangan, karakteristik ruangan yang perlu perhatian) — relevan dengan
  wewenang "kelola karakteristik ruangan" yang Sarpras miliki tapi role lain
  tidak.

## Referensi

- `docs/design/DESIGN_HISTORY.md` §5, §7, §8 item A & B
- Matriks kewenangan: [docs/prd/10-multi-tenant-user-akses.md](../prd/10-multi-tenant-user-akses.md)
- FR-18: [docs/prd/11-dashboard-laporan.md](../prd/11-dashboard-laporan.md)
- `docs/CONTEXT_VALIDATION_CONFLICTS.md` C7, C8
