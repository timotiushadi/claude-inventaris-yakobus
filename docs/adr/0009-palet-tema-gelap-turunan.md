# ADR-0009: Palet Tema Gelap sebagai Turunan Fondasi Terang

- **Status**: Proposed — menunggu ratifikasi pemilik proyek
- **Terkait**: [FOUNDATION.md](../design/FOUNDATION.md), `DESIGN_HISTORY.md` §4 & §11, K-03, UI Blueprint §9 (aksesibilitas)
- **Sumber**: Keputusan user 9 September 2026 — penukar tema dipertahankan, palet gelap dikerjakan bersamaan

## Context

Fondasi desain yang berstatus **frozen** hanya mendefinisikan **palet terang**.
Berkas sumbernya — `docs/design/_source/_ds/modernist-…/styles.css` dan lembar
`Fondasi Desain - Inventaris Aset.dc.html` — tidak memuat satu pun nilai untuk
tema gelap.

Penelusuran dokumen menghasilkan:

| Sumber | Penyebutan mode gelap |
|---|---|
| UI Blueprint v1.1 (114 screen) | **nol** |
| Seluruh PRD 00–13 | **nol** |
| `FOUNDATION.md` / `styles.css` | **nol nilai**; hanya satu kalimat di `DESIGN_HISTORY` §4 yang menyinggung elevasi "pada tema gelap" tanpa angka |

Penukar tema (`settings/appearance`, varian `.dark`, hook `use-appearance`)
datang dari starter kit Laravel, bukan dari requirement.

`DESIGN_HISTORY` §11 memberi aturan tegas untuk keadaan seperti ini:
*"When a source document doesn't answer something, say so. Flag rather than
fill."* Dua aturan karangan sudah pernah ditemukan dan ditarik di proyek ini —
urutan kategori tugas tetap, dan pemetaan blok dashboard per role.

Karena itu palet gelap **tidak** disusun diam-diam. Keputusan diambil pemilik
proyek: penukar tema dipertahankan, palet gelap diturunkan sekarang, dan
statusnya dicatat sebagai turunan.

## Decision

Palet gelap **diturunkan dari palet terang dengan lima aturan tetap**, bukan
dipilih bebas per warna:

| # | Aturan | Akibat |
|---|---|---|
| 1 | Ground dan Ink bertukar peran | Ground gelap `#201e1d` (Ink terang); teks `#f3f2f2` (Ground terang) |
| 2 | Permukaan naik satu step ramp netral | Surface gelap `#2d2b2b` (neutral-900) |
| 3 | Ramp netral dan ramp aksen **tidak diubah** | Keduanya skala mutlak. Yang berpindah hanya step mana yang dipakai tiap peran |
| 4 | Aksen memakai `accent-500` (`#ff563c`), bukan `#ec3013` | Aksen murni di atas ground gelap hanya ≈4.2:1 — di bawah AA. `accent-500` ≈5.8:1 |
| 5 | Warna tenant **tidak berubah** | Identitas tenant sama di kedua tema (K-03) |

Aturan 3 adalah yang menjaga kedisiplinan: karena ramp tidak digandakan, tidak
ada kesempatan memasukkan warna baru lewat pintu belakang tema gelap.

Nilai lengkapnya ada di `resources/css/app.css`, blok `.dark`, dengan komentar
yang mengulang kelima aturan ini di tempat.

## Consequences

- **Blok `.dark` bukan sumber kebenaran.** Bila palet terang berubah, blok gelap
  diturunkan ulang mengikuti kelima aturan — bukan disunting sendiri.
- Kontras yang sudah diperiksa terhadap ground gelap `#201e1d`:

| Token | Nilai | Rasio |
|---|---|---|
| `--foreground` | `#f3f2f2` | ≈15.8:1 |
| `--muted-foreground` | `#bab6b6` | ≈7.4:1 |
| `--primary` | `#ff563c` | ≈5.8:1 |

- Utang kontras `.text-muted` yang tercatat di `FOUNDATION.md` §9 ikut tertutup
  di kedua tema: terang memakai `neutral-700` (≈5.3:1), gelap `neutral-400`
  (≈7.4:1). Keduanya di atas AA untuk label 11–12px.
- Radius tetap 0 dan huruf tetap Archivo di kedua tema — keduanya bukan bagian
  palet, jadi tidak ikut diturunkan.
- Bila nanti diputuskan mode gelap **tidak** dipakai, yang dibuang cukup blok
  `.dark`, halaman `settings/appearance`, dan hook `use-appearance`. Palet terang
  tidak tersentuh.

## Yang masih menggantung

Fondasi asli menyinggung elevasi berbeda pada tema gelap — *"a hairline edge +
ambient darkness on a dark one"* (`DESIGN_HISTORY` §4) — tetapi tanpa nilai.
Sementara ini `--shadow-sm/md/lg` **sama di kedua tema**. Bayangan gelap di atas
ground gelap memang nyaris tak terlihat, sehingga secara praktik elevasi pada
tema gelap saat ini bertumpu pada perbedaan Surface dan Ground, bukan pada
bayangan. Ini dicatat sebagai kekurangan yang diketahui, bukan sebagai
keputusan — angkat kembali bila tampilan gelap terasa datar.

## Ratifikasi

ADR ini berstatus **Proposed**. Yang perlu ditinjau pemilik proyek: apakah
tampilan gelap hasil turunan ini dapat diterima sebagai bagian sistem. Setelah
ditinjau di layar, statusnya diubah menjadi Accepted — atau kelima aturannya
disesuaikan lalu palet diturunkan ulang.

## Referensi
- [docs/design/FOUNDATION.md](../design/FOUNDATION.md) — nilai token tema terang
- `docs/design/_source/` — berkas fondasi asli
- `resources/css/app.css` — penerapan kedua tema
