# Serah-Terima — Audit UI Blueprint, Sesi 9 dari 10

**Ditulis:** 22 September 2026 · **Sesi:** 9 (Figma pertama — design system + lima komponen bersama)
**Branch:** belum dibuat — belum ada giliran git dijalankan sesi ini
**Berkas Figma:** [Sistem Inventaris Aset — Paroki St. Yakobus](https://www.figma.com/design/imqvNls3MUlzaPLksTmrua) (`imqvNls3MUlzaPLksTmrua`), tim **Squarefood**

Catatan ini untuk sesi 10. Bacanya setelah `CLAUDE.md`, `docs/INDEX.md`, `docs/design/FOUNDATION.md`, `docs/design/UI_BLUEPRINT.md` §4/§5/§8/§9/§11, dan `docs/design/AUDIT_UIB.md` — bukan sebagai penggantinya.

Sesi ini **tidak menggambar layar mana pun**, tidak menyentuh kerangka aplikasi, tidak menyentuh tema gelap, dan tidak menyentuh `app/`, `routes/`, `database/`, `tests/`, `resources/js/`, PRD, ROADMAP, ADR, maupun dokumen arsitektur.

---

## 1. Yang selesai

| Bagian | Keadaan |
|---|---|
| Berkas Figma, tiga halaman | Dibuat: `1 · Design System & Komponen Bersama` (terisi penuh), `2 · Kerangka Aplikasi + Grup A, B, M` (kosong, jatah sesi 10), `3 · Grup Layar Lain` (kosong) |
| Variabel `Warna` | 36 — peran dasar, pembatas, ramp netral 100–900, ramp aksen 100–900, ramp aksen 2 100–900, tiga warna tenant (`tenant/sy` alias ke `accent/DEFAULT`) |
| Variabel `Ruang & Bentuk` | 14 — `space/1…8`, `radius/sm·md·lg` (semuanya 0), tebal garis seksi/baris, densitas baris 44/56, target sentuh 44 |
| Variabel `Tipografi` | 16 — `font/sans` (Archivo), `font/mono` (Roboto Mono), sepuluh langkah ukuran, tinggi baris judul/body, spasi huruf judul/kicker |
| Variabel `Komponen` | 20 — nilai piksel persis dari kelas siap salin `FOUNDATION.md` §5; empat di antaranya alias ke token §3 |
| Gaya teks | 14 (Judul H1–H6, Teks Body/Tabel/Label, Kicker, Chip, Pita, dua gaya Mono) |
| Gaya efek | 3 (`Elevasi/shadow-sm·md·lg`) |
| **Penanda Status (Kanal 1)** | Selesai — 4 varian: Aktif · Aktif — perlu perhatian · Terkunci · Keluar |
| **Penanda Kondisi Transaksi (Kanal 2)** | Selesai — 6 varian: 4 kondisi induk PRD-02 + 2 bentuk varian (Terlambat Dikembalikan, Tertahan) |
| **Pita Draft (Kanal 3)** | Selesai — 2 varian lebar (Halaman, Kartu), loreng diagonal, teks persis `FOUNDATION.md` §4 |
| **Indikator Tenant Aktif** | Selesai — 6 varian (3 tenant × dapat/tidak dapat diklik); varian dapat-diklik membawa efek cincin fokus |
| **Kartu Hasil Scan** | Selesai — 2 varian (Aplikasi lengkap; Portal Vendor tanpa Kanal 1/2), memenuhi SCR-D01 dan SCR-H03 sekaligus |
| `docs/design/FOUNDATION.md` §4 dan §5 | Diperbarui, lingkup sempit: daftar Kanal 2 disamakan PRD-02 + satu baris kelas untuk bentuk varian. Tabel nilai token §1–§3 tidak disentuh |
| `docs/design/AUDIT_UIB.md` | 3 temuan baru (U-99, U-100, U-101 — dua Terbuka, satu Ditutup pada sesi yang sama); tabel status, rekapitulasi, dan §9 baru diperbarui |
| `docs/design/UI_BLUEPRINT.md` §11.1 | Satu paragraf ditambah: tautan berkas Figma, tiga nama halaman, pola penamaan variabel |
| Pemeriksaan sendiri | Dijalankan lewat skrip: seluruh 265 node di halaman 1 diperiksa — nol fill/stroke lepas dari variabel, nol radius bukan-nol di luar frame pengelompokan varian (kosmetik, tidak dirender) |

Belum dijalankan: **giliran git** (branch, commit, push, PR). Menunggu peninjauan Anda atas hasil gambar terlebih dahulu, sesuai "Dianggap selesai bila" §8 sesi ini.

---

## 2. Prasyarat — diperiksa sendiri di awal sesi

1. **Keadaan repositori:** `main` di `cd3f2cd` (merge PR #38). Working tree bersih selain `.claude/settings.local.json` dan `Claude outputs/`.
2. **Selisih baris Blueprint:** 1.568 baris sebelum sesi ini. Satu-satunya commit setelah catatan sesi 8 adalah `c7e8dd1` (+15 −1), cocok dengan 1.554 → 1.568.
3. **Register:** dihitung sendiri dari berkas sebelum sesi ini — 98 temuan, 90 `Ditutup` · 7 `Terbuka` · 1 `Ditunda`, nomor U-01…U-98 unik.
4. **Matriks cakupan idempoten:** `python3 docs/design/_source/tools/uib_coverage.py` dari akar repo, dijalankan dua kali menghasilkan md5 sama. **Catatan untuk sesi 10:** skrip ini selalu mengubah satu baris tanggal "Dibangkitkan ulang" di berkas keluaran walau isi matriksnya sendiri tidak berubah — working tree jadi kotor sebelah walau idempoten dalam arti isi. Saya kembalikan dengan `git checkout` sebelum lanjut.
5. **120 layar §5, tanpa nomor ganda:** A 10 · B 2 · C 16 · D 2 · E 7 · F 11 · G 15 · H 7 · I 16 · J 6 · K 4 · L 15 · M 5 · N 4. `SCR-F07` dan `SCR-F10` tidak muncul sebagai baris layar.

Seluruhnya cocok. Izin hapus berkas diminta dan diberikan di awal sesi (terpakai sekali — `.git/index.lock` tertinggal dari pemeriksaan `git status` pertama).

---

## 3. Keputusan pemilik proyek di sesi ini

Jawaban empat pertanyaan wajib §4 Blueprint §11.3:

| Pertanyaan | Keputusan |
|---|---|
| Daftar kondisi transaksi `FOUNDATION.md` §4 | **(a)** Diperbarui agar sejalan PRD-02, lingkup sempit — hanya §4 dan satu baris kelas varian di §5 |
| Berkas Figma | Dibuat sesi ini, nama "Sistem Inventaris Aset — Paroki St. Yakobus", tim Squarefood |
| Penamaan variabel | Berjenjang mengikuti struktur `tailwind.config` (`accent/700`, `tenant/sy`, dst.) |
| Jejak di repositori | Catatan serah-terima + satu baris di Blueprint §11.1 |

Dua keputusan tambahan, muncul saat menggambar:

| Hal | Keputusan |
|---|---|
| Huruf monospace pengganti `ui-monospace` di Figma | **Roboto Mono** — penggantian khusus Figma; `FOUNDATION.md` tidak diubah karena `ui-monospace` tetap benar untuk kode |
| Isi Kartu Hasil Scan versi Portal Vendor | Tanpa Kanal 1 dan Kanal 2 — dicatat sebagai U-101, langsung Ditutup |

**Kendala paket Figma di tengah sesi:** panggilan sempat berhenti karena kuota bulanan paket Starter (20 panggilan/bulan) habis setelah fondasi + tiga komponen pertama. Pemilik proyek menaikkan kursi ke **Dev, paket Pro** (200 panggilan/hari, 10/menit) di tengah sesi; sisa dua komponen dan seluruh pemeriksaan dilanjutkan sesudahnya tanpa kendala lagi.

**Permintaan lain yang muncul di tengah sesi:** pemilik proyek meminta penerapan skill `antislop-ui` dan plugin GitHub eksternal "ui-ux-pro-max". Keduanya diputuskan **hanya sebagai daftar periksa tambahan** (kontras, focus state, dosis glow/shadow/radius) — nilai visual (warna/huruf/radius/bayangan) miliknya sendiri **tidak** dipakai, karena `FOUNDATION.md` tetap satu-satunya pemegang nilai visual (ST-07) dan kedua alat itu bukan bagian dari urutan sumber kebenaran proyek. Plugin "ui-ux-pro-max" tidak berhasil dipasang — bukan plugin terdaftar di katalog org, dan perintah instalnya (`/plugin marketplace add ...`) khusus Claude Code CLI, tidak tersedia di lingkungan sesi ini.

---

## 4. Temuan baru

| No | Tingkat | Inti | Status |
|---|---|---|---|
| U-99 | Major | Kode dua huruf Indikator Tenant (`text-ground` di atas warna tenant) dan Tombol utama (`bg-accent text-ground`) tidak memenuhi kontras AA 4,5:1 — SY 3,76:1, JP 3,52:1, AG 3,35:1 | Terbuka |
| U-100 | Minor | Label teks chip Kanal 2 untuk kedua varian tidak ditetapkan dokumen mana pun; digambar memakai nama kondisi induk | Terbuka |
| U-101 | Minor | Isi Kartu Hasil Scan Portal Vendor tidak dirinci Blueprint | **Ditutup** sesi ini lewat keputusan pemilik proyek |

Rincian lengkap ada di `docs/design/AUDIT_UIB.md` §6 (setelah U-98) dan §9 (Keputusan sebelum sesi 9).

**U-99 penting dibawa ke sesi 10**: kombinasi warna yang sama (`bg-accent text-ground`) dipakai di banyak elemen aktif lain yang akan digambar sesi 10 (tombol utama muncul di hampir setiap layar Grup A, B, M). Ini bukan cuma soal Indikator Tenant.

---

## 5. Pemeriksaan yang dijalankan

| Pemeriksaan | Hasil |
|---|---|
| Seluruh fill/stroke solid di halaman 1 terikat variabel | 265 node diperiksa, nol yang lepas |
| Radius nol di seluruh elemen desain | Nol pelanggaran; lima frame `COMPONENT_SET` sendiri memakai radius 5 bawaan Figma untuk pengelompokan varian — kosmetik editor, tidak pernah diekspor/dipakai kode |
| Kontras WCAG 2.2 AA | Dihitung manual (bukan dari Figma) untuk seluruh pasangan warna FOUNDATION §5 yang dipakai lima komponen. Gagal: kode tenant (lihat U-99). Lolos: badge Kanal 1 (6,4–12,6:1), chip Kanal 2 (6,4:1), pita draft (11–15:1), teks ink di atas ground/surface (13–15:1) |
| Ikon Kanal 2 | Ada di keenam varian, digambar custom sesuai makna kondisi (PO, pinjam, jam, foto, tukar, jeda) — bukan ikon generik |
| Tangkapan layar per komponen | Diambil dan diperiksa mata untuk kelima komponen — tidak ada teks terpotong, tidak ada elemen bertumpuk |

---

## 6. Hal teknis yang menghemat waktu sesi 10

- **Pola nama variabel:** `<kategori>/<sub>` mengikuti struktur `tailwind.config` di `FOUNDATION.md` §5 — `accent/700` = `accent.700` di kode, `/` setara `.`/`-`. Empat koleksi: `Warna`, `Ruang & Bentuk`, `Tipografi`, `Komponen`. Koleksi `Komponen` menyimpan nilai piksel dari kelas siap salin yang tidak berasal dari token dasar (mis. `badge/padding-x` = 10px dari `px-2.5`); yang berasal dari token dasar dibuat sebagai alias, bukan angka baru (mis. `kartu/padding` → `space/4`).
- **Kanal 1 dan Kanal 2 dipakai sebagai instance, bukan disalin bentuknya**, di dalam Kartu Hasil Scan. Untuk layar sesi 10 yang menampilkan status/kondisi aset, tarik instance dari `Penanda Status (Kanal 1)` (id `5:10`) dan `Penanda Kondisi Transaksi (Kanal 2)` (id `7:29`) — jangan menggambar ulang bentuknya.
- **Huruf monospace di Figma adalah Roboto Mono**, bukan `ui-monospace`. Dipetakan lewat variabel `font/mono` — pakai variabel ini, jangan pilih huruf mono lain secara manual.
- **Batas kuota Figma nyata dan per bulan (Starter) atau per hari (Pro Dev/Full).** Sesi 10 menggambar 17 layar + dua kerangka aplikasi — jauh lebih banyak panggilan daripada sesi ini. Pastikan paket masih Pro sebelum mulai; kalau turun ke Starter lagi, sesi 10 tidak akan muat di 20 panggilan/bulan.
- **`get_screenshot` dan setiap `use_figma` sama-sama memotong kuota** (hanya `create_new_file` dan `whoami` dikecualikan) — jangan boros tangkapan layar; satu per komponen/kelompok varian sudah cukup untuk validasi visual.
- **Frame `COMPONENT_SET` punya radius 5 bawaan Figma** yang tidak bisa disetel ke variabel `radius/sm` lewat `cornerRadius` biasa tanpa memengaruhi pembacaan — dibiarkan, karena ini bingkai pengelompokan editor, bukan elemen desain yang dirender di kode.

---

## 7. Catatan untuk sesi 10

### Tautan dan id yang dipakai ulang

- Berkas: `https://www.figma.com/design/imqvNls3MUlzaPLksTmrua`
- Halaman kerja sesi 10: `2 · Kerangka Aplikasi + Grup A, B, M` (id `4:2`)
- Komponen siap-pakai (halaman 1, id `0:1`): Penanda Status `5:10` · Penanda Kondisi Transaksi `7:29` · Pita Draft `9:159` · Indikator Tenant Aktif `14:35` · Kartu Hasil Scan `16:37`

### Keputusan yang masih terbuka, dibawa ke sesi 10 atau sesudahnya

| Hal | Temuan | Menunggu |
|---|---|---|
| Kontras kode tenant dan tombol utama | U-99 | Keputusan pemilik proyek atas `FOUNDATION.md` §5 — penting sebelum tombol utama digambar berulang kali di sesi 10 |
| Label teks varian Kanal 2 | U-100 | Keputusan pemilik proyek — mempengaruhi kunci `ui.condition.*` yang ditulis sesi 10 dan sesudahnya |
| Tema gelap | U-14 | ADR-0009 masih Proposed — tidak digambar sesi 10 (ST-11) |
| Dasar OCR | U-32 | ROADMAP §9 butir 4.11, Fase 4 |
| Angka pemakaian master per tenant | U-63 | PRD-01 dan PRD-10 |

### Sebelum di-commit

Sesuai §8 sesi ini: hasil gambar perlu ditinjau pemilik proyek dulu sebelum apa pun di-commit. Belum ada giliran git yang dimulai.

---

## 8. Keadaan repositori saat sesi ditutup

| Hal | Keadaan |
|---|---|
| Remote | `https://github.com/timotiushadi/claude-inventaris-yakobus.git` |
| Default branch | `main` di `cd3f2cd` (tidak berubah sepanjang sesi) |
| Branch kerja | Belum dibuat |
| Berkas berubah, belum di-add/commit | `docs/design/AUDIT_UIB.md`, `docs/design/FOUNDATION.md`, `docs/design/UI_BLUEPRINT.md`, catatan serah-terima ini (baru) |
| Giliran git | Belum diminta/dimulai sesi ini |

`git add` akan dijalankan dengan path eksplisit saat giliran dimulai, tidak pernah `-A` (`docs/PARALLEL_SESSIONS.md`).

---

## 9. Aturan kerja yang berlaku

- Kumpulkan pertanyaan terbuka sebelum mulai, sajikan untung-ruginya dalam tabel beserta saran, tunggu jawaban — dijalankan di awal sesi (empat pertanyaan §4) dan sekali lagi di tengah sesi saat dua hal baru muncul (huruf mono, isi kartu vendor).
- Bahasa Indonesia, setiap kode rujukan dijelaskan dengan kalimat biasa di sebelahnya.
- Menemukan pertentangan atau kekosongan aturan: **STOP, laporkan, jangan mengarang aturan di Figma** (ST-12). Sesi ini berhenti dua kali: kontras kode tenant (U-99) dan label varian Kanal 2 (U-100) — keduanya dicatat sebagai temuan, bukan ditambal di kanvas.
- Nilai visual hanya dari `FOUNDATION.md` §5 (ST-07) — termasuk saat mengevaluasi masukan dari skill/plugin eksternal (antislop-ui, ui-ux-pro-max): dipakai sebagai daftar periksa saja, nilainya sendiri tidak diambil.
- Temuan tidak pernah dihapus; yang berubah hanya statusnya, disertai tanggal dan alasan di kolom Catatan Penutupan.
- ADR Accepted dan `FOUNDATION.md` tidak dibuka ulang sepihak — perubahan §4/§5 sesi ini eksplisit disetujui pemilik proyek, bukan inisiatif sendiri.
