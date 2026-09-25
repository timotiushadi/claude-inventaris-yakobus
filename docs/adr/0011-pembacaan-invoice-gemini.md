# ADR-0011: Pembacaan Invoice memakai Gemini (menggantikan AD-10)

- **Status**: Accepted
- **Terkait**: AD-10 (MRD v9.5 — digantikan), NFR-09 (direvisi), FR-05 tahap 2-4, BR-116, BR-117, BR-118, UI Blueprint SCR-C07 dan SCR-C08, `docs/ROADMAP.md` §9 butir 4.11
- **Sumber**: Keputusan eksplisit pemilik proyek (25 September 2026), pada sesi perencanaan checkpoint kerja Fase 4, dilengkapi pilihan tier pada hari yang sama (issue #107)

## Context

MRD v9.5 menetapkan pembacaan invoice (FR-05 tahap 2) memakai OCR pustaka sumber
terbuka:

| Aturan | Bunyi MRD v9.5 |
| --- | --- |
| AD-10 | OCR: library open-source (kandidat Tesseract / PaddleOCR). Alasan: hindari biaya API komersial (NFR-09) |
| NFR-09 | OCR memakai library open-source & gratis, menghindari biaya berlangganan API komersial |

Keduanya berstatus berlaku. Pemilik proyek memutuskan pembacaan invoice memakai Gemini,
layanan AI dari Google yang dipanggil lewat API. Keputusan itu bertentangan langsung
dengan kedua aturan di atas, jadi dicatat lewat ADR ini sesuai §22 Change Control —
bukan diterapkan diam-diam.

Invoice paroki berupa foto nota toko, struk, dan PDF dengan tata letak yang tidak
seragam. OCR pustaka lokal hanya mengubah gambar menjadi teks mentah; memilah teks itu
menjadi nama barang, jumlah, dan nominal masih perlu aturan buatan sendiri yang rapuh
terhadap tata letak baru. Gemini membaca gambar atau PDF dan langsung mengembalikan isian
terstruktur.

## Decision

Pembacaan invoice pada SCR-C07 memakai **Gemini API, tier gratis**. Cakupannya hanya
**membaca teks** invoice (nama barang, deskripsi, jumlah, nominal, nomor nota, tanggal,
nama pemasok) dan mengisi form. Seluruh aturan lain di FR-05 tetap berlaku.

| # | Hal | Keputusan |
| - | --- | --- |
| 1 | Syarat "open-source dan gratis" NFR-09 | Dilonggarkan **hanya untuk pembacaan invoice**. Prinsip NFR-09 tetap berlaku untuk bagian sistem lain |
| 2 | Pustaka OCR AD-10 (Tesseract / PaddleOCR) | Digantikan Gemini |
| 3 | Privasi data invoice | Boleh dikirim ke Google, **dengan syarat** layar unggah invoice menampilkan pemberitahuan kepada petugas sebelum berkas diunggah. Pemberitahuan wajib menyebut dua hal: isi invoice dikirim ke Google untuk dibaca otomatis, dan di tier gratis isi itu dapat dipakai Google untuk memperbaiki produknya |
| 4 | Pemilahan item invoice (SCR-C08, FR-05 tahap 3) | **Tetap manusia.** Petugas yang memilih baris mana jadi aset dan mana jadi biaya lain-lain. Gemini tidak memutuskan pemilahan |
| 5 | Hasil mentah bacaan (BR-117) | **Tidak disimpan.** Yang tersimpan hanya isian yang sudah dikonfirmasi atau disunting petugas (FR-05 tahap 4). Berkas invoice sendiri tetap disimpan dan disalin ke tiap aset hasil invoice itu (BR-116) |
| 6 | Layanan gagal, tidak terjangkau, atau kuota habis (BR-118) | Sama seperti aturan OCR gagal: form kosong, petugas mengisi manual. Bukan galat yang menghentikan alur |
| 7 | Tier | **Tier gratis.** Dipilih pemilik proyek 25 September 2026 dengan menyadari bahwa isi yang dikirim lewat tier gratis dapat dipakai Google untuk memperbaiki produknya, sedangkan tier berbayar tidak ([halaman harga Gemini API](https://ai.google.dev/gemini-api/docs/pricing), diperiksa 25 September 2026) |

**Keputusan ini sementara.** Pemilik proyek menegaskan (25 September 2026) bahwa prinsip
open-source dan gratis NFR-09 tetap berlaku; Gemini dipakai dulu karena untuk saat ini
paling praktis. Pengganti yang sudah dibandingkan dan sesuai prinsip itu, bila nanti
Gemini ditinggalkan: teks diambil langsung dari PDF digital, foto nota dibaca Tesseract.js
di browser petugas, dan sisanya diisi manual dengan pratinjau invoice di samping form.
Mengganti Gemini dengan susunan itu membutuhkan ADR baru yang menggantikan ADR ini.

Nama model Gemini **tidak** dikunci di ADR ini. Model dipilih lewat konfigurasi aplikasi,
sehingga pindah versi model tidak membutuhkan ADR baru selama keenam butir di atas tetap
dipenuhi.

## Alternatif yang ditolak

| Alternatif | Alasan ditolak |
| --- | --- |
| OCR pustaka lokal (Tesseract / PaddleOCR), AD-10 asli | Hanya menghasilkan teks mentah; pemilahan ke isian terstruktur butuh aturan buatan sendiri yang rapuh terhadap tata letak nota yang beragam |
| Susunan open-source tanpa AI (teks PDF digital + Tesseract.js di browser + isian manual) | Sesuai prinsip NFR-09 dan data tidak keluar dari paroki, tetapi akurasi pada foto nota lebih rendah dan pemilahan teks butuh aturan buatan sendiri. Ditunda sebagai calon pengganti, bukan ditolak permanen (lihat Decision) |
| Menunda fitur baca invoice | Pemilik proyek memilih fitur ini ada di Fase 4 |
| Gemini tier berbayar | Ditawarkan sebagai pilihan yang lebih melindungi data invoice. Pemilik proyek memilih tier gratis dengan pemberitahuan yang menyebut risikonya (butir 7). Bisa dipindah ke tier berbayar kapan saja tanpa ADR baru — cukup ganti kunci API dan perbarui teks pemberitahuan |
| Menyerahkan pemilahan item ke model | Pemilahan manual dan konfirmasi manual adalah pertahanan kualitas data yang disengaja (ROADMAP §9 4.11 Catatan), bukan kekurangan yang menunggu otomatisasi |

## Consequences

- **Kuota dan ketersediaan.** Tier gratis punya batas permintaan. Saat batas tercapai,
  alur jatuh ke isian manual (butir 6), jadi pencatatan aset tidak pernah terhenti karena
  Gemini.
- **Biaya.** Tidak ada biaya selama tier gratis. Pindah ke tier berbayar akan
  menimbulkan biaya pemakaian; itu keputusan pemilik proyek, bukan keputusan teknis.
- **Privasi.** Nama pemasok, nominal, dan nomor nota keluar dari server paroki ke Google.
  Teks pemberitahuan (butir 3) ditulis di `lang/id/` (ADR-0010) dan wajib diperbarui bila
  tier berubah.
- **Kunci API** disimpan di `.env` (mis. `GEMINI_API_KEY`), tidak pernah di-commit.
  Tanpa kunci, fitur berperilaku seperti layanan gagal (butir 6).
- **Test** tidak memanggil Gemini sungguhan. Pemanggilan dibungkus satu kelas yang dapat
  diganti tiruan di test, termasuk tiruan untuk keadaan gagal dan kuota habis.
- **Istilah "OCR"** di PRD-03 dan UI Blueprint tetap dipakai sebagai nama fungsi
  (membaca teks dari gambar invoice), tidak lagi berarti pustaka OCR tertentu.
- **Implementasi** mengikuti checkpoint 4.2 (`docs/ROADMAP.md` §20B).

## Referensi

- `docs/ROADMAP.md` §9 butir 4.11 — riwayat keputusan dan enam pertanyaan asal
- `docs/handoff/2026-09-25-fase-4-kickoff.md` §3A
- `docs/prd/13-non-functional-requirements.md` NFR-09 _(diubah 25 Sep 2026)_
- `docs/architecture/overview.md` AD-10 _(revisi)_
- `docs/design/AUDIT_UIB.md` U-32
