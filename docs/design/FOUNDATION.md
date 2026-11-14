# Fondasi Desain — Nilai Token yang Berlaku

**Status:** Frozen. Dipulihkan 6 September 2026 dari sumber aslinya.
**Sumber:** `docs/design/_source/` — berkas asli dari Claude Design, disimpan apa adanya sebagai bukti asal nilai.

| Berkas sumber                                                           | Isi                                                                                                                                   |
| ----------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------- |
| `_source/Fondasi Desain - Inventaris Aset.dc.html`                      | Lembar fondasi 9 seksi — token, tiga kanal, indikator tenant, tabel, form, state, aksesibilitas, konfigurasi Tailwind, peta shadcn/ui |
| `_source/_ds/modernist-a0c0ebd9-8bc0-4f88-be98-49918db62b9d/styles.css` | Design system Modernist — **sumber kebenaran seluruh nilai warna, tipografi, ruang, radius, elevasi**                                 |
| `_source/support.js`                                                    | Runtime kanvas Claude Design. Tidak dipakai aplikasi                                                                                  |

Berkas `.dc.html` dapat dibuka langsung di browser dari folder itu — rujukan `_ds/…/styles.css` dan `support.js` bersifat relatif dan sudah lengkap.

> **Aturan pertama.** `styles.css` adalah sumber kebenaran. Jangan menulis hex baru di luar tabel di bawah. Mekanisme boleh berubah (Tailwind v3 config → v4 `@theme`); tampilannya tidak. _Pengecualian tercatat: ramp peringatan (amber) ditambah 24 September 2026, checkpoint 3.3c, keputusan pemilik proyek — lihat §1._

---

## 1. Warna

### Peran dasar

| Peran    | Variabel           | Nilai                                          |
| -------- | ------------------ | ---------------------------------------------- |
| Ground   | `--color-bg`       | `#f3f2f2`                                      |
| Surface  | `--color-surface`  | `#eae9e9`                                      |
| Ink      | `--color-text`     | `#201e1d`                                      |
| Aksen    | `--color-accent`   | `#ec3013`                                      |
| Aksen 2  | `--color-accent-2` | `#e15b47`                                      |
| Pembatas | `--color-divider`  | `color-mix(in srgb, #201e1d 40%, transparent)` |

Aksen dipakai untuk **aksi utama dan penekanan kecil saja**. Untuk teks seukuran paragraf berwarna aksen, pakai `--color-accent-700` agar kontras memenuhi 4.5:1 di atas ground.

### Ramp netral

| Step | Nilai     |     | Step | Nilai     |
| ---- | --------- | --- | ---- | --------- |
| 100  | `#f8f4f4` |     | 600  | `#7d7979` |
| 200  | `#eae7e7` |     | 700  | `#605d5d` |
| 300  | `#d7d3d3` |     | 800  | `#444141` |
| 400  | `#bab6b6` |     | 900  | `#2d2b2b` |
| 500  | `#9b9797` |     |      |           |

### Ramp aksen

| Step | Nilai     |     | Step | Nilai     |
| ---- | --------- | --- | ---- | --------- |
| 100  | `#fff2ef` |     | 600  | `#dd2b0f` |
| 200  | `#ffe0d9` |     | 700  | `#ae1800` |
| 300  | `#ffc4b8` |     | 800  | `#7c1405` |
| 400  | `#ff9783` |     | 900  | `#4d170e` |
| 500  | `#ff563c` |     |      |           |

### Ramp aksen 2

| Step | Nilai     |     | Step | Nilai     |
| ---- | --------- | --- | ---- | --------- |
| 100  | `#fff2ef` |     | 600  | `#c94b39` |
| 200  | `#ffe0da` |     | 700  | `#9e3526` |
| 300  | `#ffc4b9` |     | 800  | `#71261b` |
| 400  | `#ff9784` |     | 900  | `#471d16` |
| 500  | `#ef6853` |     |      |           |

Keempat ramp dibangkitkan di OKLCH pada **satu skala lightness bersama**, sehingga step yang sama pada peran berbeda punya nilai visual yang sepadan.

### Ramp peringatan (amber) _(ditambah 24 September 2026, checkpoint 3.3c, keputusan pemilik proyek)_

Alasan: warning dan error memakai pasangan warna yang sama (`bg-accent-100` + `text-accent-800`), sehingga warning tampil seperti error dan melanggar S-03 (§8). Ramp ini khusus **warning yang tidak memblokir**. Error tetap memakai ramp aksen; tombol utama dan indikator tenant tidak berubah.

Diturunkan dari ramp aksen: lightness OKLCH tiap step sama dengan step aksen yang bernomor sama, hue dipindah ke 78° (amber; aksen ada di sekitar 30°), chroma dibatasi agar tetap di dalam gamut sRGB. Skala mutlak, sama di kedua tema.

| Step | Nilai     |     | Step | Nilai     |
| ---- | --------- | --- | ---- | --------- |
| 100  | `#fbf4eb` |     | 600  | `#a17007` |
| 200  | `#f5e6ce` |     | 700  | `#7c5503` |
| 300  | `#eecfa1` |     | 800  | `#593c02` |
| 400  | `#e5ac4d` |     | 900  | `#3c2701` |
| 500  | `#c78b03` |     |      |           |

| Peran            | Tema terang              | Tema gelap               | Kontras yang diukur                       |
| ---------------- | ------------------------ | ------------------------ | ----------------------------------------- |
| Latar            | `warning-200`            | `warning-900`            | —                                         |
| Teks dan ikon    | `warning-800`            | `warning-200`            | 8,25:1 (terang) · 11,53:1 (gelap)         |
| Garis atas-bawah | `warning-600`            | `warning-500`            | 3,89:1 (terang) · 5,63:1 (gelap) terhadap ground |

Warna **bukan satu-satunya penanda**: warning selalu membawa ikon segitiga dan garis tebal atas-bawah, sedangkan error memakai kotak bergaris `border-2` aksen. Ramp ini hanya untuk warning; jangan dipakai sebagai warna sukses (fondasi tetap tidak punya warna sukses).

### Warna tenant (K-03)

| Tenant                    | Nilai                             | Catatan                                                               |
| ------------------------- | --------------------------------- | --------------------------------------------------------------------- |
| **SY** Paroki St. Yakobus | `var(--color-accent)` · `#ec3013` | Aksen sistem. Tenant induk memakai warna merek                        |
| **JP** Kapel John Paul II | `oklch(0.60 0.148 252)`           | Lightness & chroma disamakan dengan aksen SY                          |
| **AG** Stasi Agustinus    | `oklch(0.60 0.128 152)`           | Chroma diturunkan sedikit — hijau tampil lebih terang pada nilai sama |

> Warna tenant **tidak pernah** dipakai pada tombol, badge status, atau chip kondisi. Satu-satunya pemakaian: indikator tenant aktif, pita tenant pada dokumen cetak, dan kartu pada SCR-A02.

---

## 2. Tipografi — Archivo

Satu keluarga huruf untuk judul dan teks. Bobot yang dipakai: 400, 600, 800.

| Peran  | Ukuran / bobot                        | Contoh                                              |
| ------ | ------------------------------------- | --------------------------------------------------- |
| H1     | 42 / 800                              | Dashboard                                           |
| H2     | 32 / 800                              | —                                                   |
| H3     | 25 / 800                              | Daftar Aset                                         |
| H4     | 20 / 800                              | —                                                   |
| H5     | 16 / 800                              | Item Anak Tipe B                                    |
| H6     | 13 / 800, uppercase, tracking `.08em` | —                                                   |
| Body   | 15 / 400, line-height 1.55            | Sibori kuningan berlapis emas, Sakristi Kanan Altar |
| Tabel  | 14 / 400                              | SY-070-000015-2026                                  |
| Label  | 12 / 400                              | Tanggal Perolehan                                   |
| Kicker | 11 / 600                              | Kondisi Transaksi                                   |

Judul: line-height 1.12, letter-spacing −0.015em.

> Nomor aset, nomor PO, nomor ruangan, dan token **selalu** `ui-monospace` — supaya digit sejajar saat mata memindai kolom tabel.

---

## 3. Ruang, radius, elevasi

| Token               | Nilai                                                      | Dipakai untuk     |
| ------------------- | ---------------------------------------------------------- | ----------------- |
| `--space-1`         | 4px                                                        |                   |
| `--space-2`         | 8px                                                        |                   |
| `--space-3`         | 12px                                                       | padding sel tabel |
| `--space-4`         | 16px                                                       |                   |
| `--space-6`         | 24px                                                       | jarak antar blok  |
| `--space-8`         | 32px                                                       | jarak antar seksi |
| `--radius-sm/md/lg` | **0px**                                                    | seluruh tingkat   |
| `--shadow-sm`       | `0 1px 2px color-mix(in srgb, #2d2b2b 14%, transparent)`   | kartu             |
| `--shadow-md`       | `0 3px 10px color-mix(in srgb, #2d2b2b 16%, transparent)`  | tidak dipakai popover: popover tanpa bayangan, cukup garis tepi 2px (keputusan pemilik proyek 30 September 2026, review #127) |
| `--shadow-lg`       | `0 12px 32px color-mix(in srgb, #2d2b2b 22%, transparent)` | dialog            |

Radius **0px di seluruh tingkat**. Pembatas antar seksi selalu **2px**; pembatas antar baris **1px**.

### Densitas baris

Dua tinggi baris: **44px** (padat, meja) dan **56px** (nyaman, sentuh). Target sentuh minimum **44×44px** pada seluruh aksi di layar ponsel. Tombol SCAN pada bar bawah ponsel 56px, dan satu-satunya tombol berisi aksen di bar itu.

---

## 4. Tiga kanal penanda (K-06, FR-20)

Satu aset dapat menyandang ketiganya sekaligus. Ketiganya **tidak boleh** terbaca sebagai satu jenis hal — dibedakan lewat **bentuk**, bukan sekadar warna.

| Kanal | Isi                        | Bentuk                         | Kardinalitas    |
| ----- | -------------------------- | ------------------------------ | --------------- |
| 1     | Status Aset                | **Badge padat**                | tepat satu      |
| 2     | Kondisi Transaksi          | **Chip bergaris tepi + ikon**  | nol atau banyak |
| 3     | Keadaan Pencatatan (Draft) | **Pita selebar halaman/kartu** | nol atau satu   |

### Kelompok badge Kanal 1 — dari penanda perilaku, bukan nama status

| Status                   | `dihitung_aset_aktif` | `wajib_diaudit` | `mengunci_transaksi` | Kelompok badge          |
| ------------------------ | :-------------------: | :-------------: | :------------------: | ----------------------- |
| Baik                     |           ✓           |        ✓        |          –           | Aktif                   |
| Rusak Ringan             |           ✓           |        ✓        |          –           | Aktif — perlu perhatian |
| Rusak Berat              |           ✓           |        ✓        |          –           | Aktif — perlu perhatian |
| Hilang                   |           ✓           |        ✓        |          ✓           | Terkunci                |
| Dalam Proses Penghapusan |           ✓           |        –        |          ✓           | Terkunci                |
| Dihapus                  |           –           |        –        |          ✓           | Keluar                  |
| Dihibahkan               |           –           |        –        |          ✓           | Keluar                  |
| Nonaktif (Diganti)       |           –           |        –        |          ✓           | Keluar                  |

> **Catatan 29 September 2026 (C17).** Pembeda "Aktif — perlu perhatian" tidak dapat diturunkan dari ketiga penanda (Baik, Rusak Ringan, Rusak Berat berpenanda identik menurut PRD-02, yang berperingkat di atas dokumen ini). Keputusan pemilik proyek: badge tetap **tiga kelompok** (aktif, terkunci, keluar); baris "perlu perhatian" di tabel ini belum berlaku sampai ada penanda baru dan perubahan PRD-02. Lihat `docs/CONTEXT_VALIDATION_CONFLICTS.md` C17.

Status tambahan buatan Admin mengambil kelompok badge dari kombinasi ketiga penandanya, **bukan** dari daftar nama yang ditulis di kode (DD-46, BR-165).

> **Catatan 3 Oktober 2026 (4.5b).** `StatusBadge` pada tabel Daftar Komponen Item Anak Tipe B (SCR-C13) adalah status **komponen**, satu per komponen, bukan status aset; aturan kelompok dan bentuknya sama. Badge status aset tetap satu di header Detail Aset.

### Kanal 2 — aturan bentuk

Isi yang mungkin _(diperbarui 22 September 2026, sesi 9 Figma, agar sejalan PRD-02 — lihat AUDIT_UIB.md U-99 s/d U-101 dan Blueprint §4.4)_: Dalam PO Aktif · Sedang Dipinjamkan (varian: Terlambat Dikembalikan) · Hasil Impor — Foto Belum Lengkap · Dalam Proses Hibah Antar Tenant (varian: Tertahan). Isi daftar ini mengikuti `docs/prd/02-master-status-aset.md` § Kondisi Transaksi BUKAN Status — Daftar Tertutup, yang berperingkat lebih tinggi (`docs/INDEX.md` § Source of Truth Priority); baris ini hanya menyalinnya di sini agar bentuk dan isi tidak berselisih lagi. Varian tampil sebagai bentuk lain dari chip induknya, bukan chip kedua. Label teks varian ditetapkan sebagian _(20 Oktober 2026, keputusan pemilik, U-100)_: **di dalam popover chip kompak** teks varian ("Terlambat Dikembalikan", "Tertahan", kunci `condition_chip.on_loan_overdue_sr` / `grant_in_process_held_sr`) boleh ditampilkan di bawah nama kondisi induk; **di luar popover** (chip penuh dan badge tanpa popover) label tetap nama kondisi induk, dibedakan lewat bentuk (ikon + garis `accent-700`) dan teks `sr-only` untuk pembaca layar.

Chip **tidak pernah** diberi isian warna — isian adalah bahasa Kanal 1. **Ikon wajib ada**: tanpa ikon, chip bergaris tipis terlalu mirip badge saat dilihat sekilas di kolom tabel yang sempit. Aturan awal: selalu diletakkan pada baris berbeda dari badge status, tidak pernah bersebelahan langsung. _Diubah oleh amandemen 20 Oktober 2026 di bawah untuk bentuk kompak._

> **Amandemen 20 Oktober 2026 (issue #192, keputusan pemilik setelah uji di ponsel) — bentuk kompak.** Di daftar dan kartu yang padat (semua pemakaian `AssetTable`: Daftar Aset, serta daftar aset per ruangan, yaitu tab Daftar Aset di Detail Ruangan dan halaman QR Ruangan; tabel dan kartu ponsel), chip Kanal 2 boleh tampil sebagai **chip kecil bergaris tepi berisi ikon saja** (`ConditionChip compact`): bentuk, garis, ikon, dan varian (Terlambat Dikembalikan, Tertahan: garis aksen 1,5px) sama dengan chip penuh, jadi tetap Kanal 2 dan tetap tanpa isian warna. Label penuh dan teks varian muncul di popover (keputusan U-100, 20 Oktober 2026) saat diketuk (ponsel), disorot kursor, atau difokus keyboard; Esc menutupnya. Teks `sr-only` di dalam tombol menjaga pembaca layar tetap membaca label penuh (warna dan ikon bukan satu-satunya penanda, §9). Area ketuk 44px dibuat dengan area tak terlihat yang menjorok keluar, tanpa menambah tinggi baris. Karena bentuknya sudah beda dari badge padat, pemilik mengizinkan chip ikon berada di **baris yang sama** dengan badge status (tabel desktop) atau di baris meta (kartu ponsel); aturan "baris berbeda" di atas berlaku untuk **chip berlabel penuh**, yang tetap dipakai di Detail Aset dan kartu hasil pindai. Daftar isi dan label chip tidak berubah (PRD-02).

### Kanal 3 — pita draft

Selebar halaman atau selebar kartu, sehingga tidak mungkin tertukar dengan dua kanal lain. Isi: `DRAFT — Belum bernomor · QR terbit setelah finalisasi · Tidak dihitung pada statistik dan tidak masuk audit`.

> `StatusBadge`, `ConditionChip`, dan `DraftBanner` adalah **tiga komponen terpisah** yang sengaja tidak berbagi kode, supaya developer berikutnya tidak bisa menggabungkannya.

### Penanda tenggat Item Anak — DueMarker _(ditambah 3 Oktober 2026, checkpoint 4.5a, G-37)_

Penanda tenggat kewajiban berjadwal (Item Anak Tipe A) di kolom Penanda tabel/kartu Detail Aset. Ia **bukan** Kanal 1, 2, atau 3: ia tidak mewakili kondisi aset, hanya keadaan satu kewajiban, jadi tidak ikut aturan kardinalitas ketiga kanal. Komponen terpisah (`due-marker.tsx`), tidak berbagi kode dengan `StatusBadge`, `ConditionChip`, maupun `DraftBanner`. **Teks dan ikon selalu ada** (warna bukan satu-satunya pembeda, §9); ikon `aria-hidden`.

| Keadaan | Bentuk | Terang | Gelap | Ikon |
| ------- | ------ | ------ | ----- | ---- |
| Mendekati ("Mendekati · N hari" / "Jatuh tempo hari ini") | Berbingkai 1px, berlatar | latar `warning-200`, garis `warning-600`, teks/ikon `warning-800` | latar `warning-900`, garis `warning-500`, teks/ikon `warning-200` | jam (`Clock`) |
| Lewat ("Lewat · N hari", N = nilai mutlak) | Berbingkai 2px, tanpa latar | garis dan teks/ikon `accent-700` | garis dan teks/ikon `accent-500` | segitiga peringatan (`TriangleAlert`) |
| Aman | Teks polos, tanpa kotak dan tanpa ikon | teks `foreground` | sama | -- |
| Nonaktif | Garis netral 1px, tanpa latar | garis `foreground/40`, teks/ikon `foreground/70` | sama | jeda (`Pause`) |
| Selesai | Garis netral 1px, tanpa latar | garis `foreground/40`, teks/ikon `foreground` | sama | centang (`Check`) |

Prioritas tampilan: Selesai, lalu Nonaktif, lalu keadaan dari server. Kewajiban aktif tanpa tenggat aktif tampil "—", bukan "Aman". Kontras yang dihitung: Mendekati terang 8,25:1 (teks) dan 3,89:1 (garis terhadap ground), gelap 11,53:1 dan 5,63:1; Lewat terang 6,41:1, gelap 5,26:1.

> **Dipakai juga oleh Jadwal Pemeliharaan _(ditambah 27 Oktober 2026, checkpoint 6.4b, K-4)_.** `DueMarker` dipakai APA ADANYA untuk tenggat Jadwal Pemeliharaan: kolom Jatuh Tempo SCR-G01 dan "Tenggat berikutnya" di tab Jadwal SCR-C15 (pemetaan tunggal dari `due_state` server di `schedule-due-marker.tsx`; Jatuh tempo hari ini = Mendekati 0 hari; Aman = bulan berikutnya dan sesudahnya; Nonaktif = jadwal nonaktif). Tidak ada varian baru dan tidak ada badge merah padat (K-06). Tidak dipasang di header Detail Aset maupun Daftar Aset.

> **Kemiripan dengan chip Kanal 2 (terbuka, C21).** Bentuk berbingkai-ber-ikon DueMarker "Lewat" (garis `accent-700`, ikon, tanpa isian) mirip chip Kanal 2 "terlambat" (§5), padahal K-06 mensyaratkan ketiga kanal tidak terbaca sebagai satu jenis hal. Bentuk ini sudah disetujui pemilik proyek di Figma dan **tidak diubah**. Pembedanya: tempat (kolom Penanda tabel Item Anak, bukan kolom kondisi aset), teks "Lewat · N hari" yang selalu menyebut jumlah hari, dan garis 2px (chip 1,5px). Dicatat terbuka sebagai C21 di `CONTEXT_VALIDATION_CONFLICTS.md` sampai pemilik proyek menegaskan.

---

## 5. Konfigurasi Tailwind

```js
theme: {
  extend: {
    colors: {
      ground:  'var(--color-bg)',
      surface: 'var(--color-surface)',
      ink:     'var(--color-text)',
      accent:  { DEFAULT:'var(--color-accent)', 100:'var(--color-accent-100)', 300:'var(--color-accent-300)',
                 600:'var(--color-accent-600)', 700:'var(--color-accent-700)', 800:'var(--color-accent-800)' },
      neutral: { 100:'var(--color-neutral-100)', 300:'var(--color-neutral-300)', 500:'var(--color-neutral-500)',
                 600:'var(--color-neutral-600)', 800:'var(--color-neutral-800)', 900:'var(--color-neutral-900)' },
      warning: { 100:'var(--color-warning-100)', 200:'var(--color-warning-200)', 500:'var(--color-warning-500)',
                 600:'var(--color-warning-600)', 800:'var(--color-warning-800)', 900:'var(--color-warning-900)' },
      tenant:  { sy:'var(--color-accent)', jp:'oklch(0.60 0.148 252)', ag:'oklch(0.60 0.128 152)' },
    },
    borderRadius: { none:'0', sm:'0', DEFAULT:'0', md:'0', lg:'0', xl:'0', full:'0' },
    fontFamily:   { sans:['Archivo','system-ui','sans-serif'], mono:['ui-monospace','Menlo','monospace'] },
    borderColor:  { DEFAULT:'var(--color-divider)' },
    boxShadow:    { sm:'var(--shadow-sm)', md:'var(--shadow-md)', lg:'var(--shadow-lg)' },
  }
}
```

> Seluruh nilai `borderRadius` **sengaja dipaksa 0** — supaya `rounded-lg` yang tanpa sengaja tersalin dari contoh shadcn tidak merusak sistem.

### Kelas siap salin

| Komponen                 | Kelas                                                                                                                                                                                    |
| ------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Badge status — aktif  _(diubah 29 September 2026, disetujui pemilik proyek: kelas mengikuti kode `StatusBadge` — teks terang `text-white` di atas latar gelap/aksen `accent-700`; ukuran `px-2 py-1 text-[13px] font-bold`)_ | `rounded-none border-transparent px-2 py-1 text-[13px] font-bold bg-neutral-800 text-white`, diawali ikon 12px (`CircleDot`)                                                                                              |
| Badge status — perhatian _(tidak dipakai, 29 September 2026: kelompok keempat tidak dibangun, lihat C17 di `CONTEXT_VALIDATION_CONFLICTS.md`)_ | `inline-flex items-center px-2.5 py-1 text-[11px] font-semibold bg-accent-300 text-accent-800`                                                                                           |
| Badge status — terkunci _(diubah 29 September 2026, lihat baris aktif)_ | `rounded-none border-transparent px-2 py-1 text-[13px] font-bold bg-accent-700 text-white`, diawali ikon `Lock`                                                                                               |
| Badge status — keluar _(diubah 29 September 2026, lihat baris aktif)_ | `rounded-none border-transparent px-2 py-1 text-[13px] font-bold bg-neutral-300 text-neutral-900`, diawali ikon `LogOut`                                                                                         |
| Chip kondisi transaksi   | `inline-flex items-center gap-1.5 px-2 py-0.5 text-[11px] border-[1.5px] border-ink`                                                                                                     |
| Chip kondisi — kompak _(ditambah 20 Oktober 2026, issue #192)_ | `relative z-10 inline-flex size-7 items-center justify-center border border-neutral-700 bg-transparent after:absolute after:-inset-2` (ikon 14px, label di popover; area ketuk 44px). Varian terlambat/tertahan: `border-[1.5px] border-accent-700 text-accent-700` seperti baris di bawah |
| Chip kondisi — terlambat | `inline-flex items-center gap-1.5 px-2 py-0.5 text-[11px] border-[1.5px] border-accent-700 text-accent-700`                                                                              |
| Chip kondisi — varian (Terlambat Dikembalikan, Tertahan) _(baris ditambah 22 September 2026)_ | Sama seperti "Chip kondisi — terlambat" di atas: `border-accent-700 text-accent-700`, ikon berbeda per varian. Satu kelas melayani kedua varian, karena keduanya bentuk lain dari chip induknya, bukan penanda baru |
| Pita draft               | `flex items-center gap-3.5 w-full border-2 border-ink px-4 py-3 text-[13px] bg-[repeating-linear-gradient(135deg,theme(colors.neutral.300)_0_10px,theme(colors.neutral.100)_10px_20px)]` |
| Indikator tenant         | `inline-flex h-[34px] items-stretch border-[1.5px]` · kode: `flex items-center px-2.5 bg-tenant-sy text-ground font-mono font-bold text-[20px]` _(dinaikkan dari 13px 22 September 2026, U-99 — ambang teks besar AA)_ |
| Tombol utama             | `inline-flex items-center gap-1.5 px-4 py-2 text-[20px] font-extrabold bg-accent text-ground hover:bg-accent-600 active:bg-accent-700 disabled:opacity-45` _(dinaikkan dari text-sm 22 September 2026, U-99 — ambang teks besar AA)_ |
| Tombol sekunder          | `inline-flex items-center gap-1.5 px-4 py-2 text-sm font-extrabold border border-[var(--color-divider)] hover:bg-ink/[0.07]`                                                             |
| Input _(diubah 29 September 2026, keputusan pemilik proyek, temuan review #125: semula `caret-accent focus-visible:border-accent focus-visible:outline-none`. `outline-none` menghapus fokus keyboard yang menurut §9 tidak pernah boleh dihapus, dan `accent` di kode shadcn berarti permukaan hover lembut, bukan aksen merek (§10). Kini garis fokus global (baris "Fokus (global)") tetap menyala dan aksen merek ditulis `primary`)_ | `w-full min-h-9 px-2.5 py-1.5 text-sm bg-surface border border-[var(--color-divider)] caret-primary focus-visible:border-primary` |
| Header tabel             | `text-left text-[11px] uppercase tracking-[0.08em] text-ink/60 px-2 py-2 border-b-2 border-[var(--color-divider)]`                                                                       |
| Sel tabel                | `px-2 py-2 text-sm border-b border-[var(--color-divider)] group-hover:bg-ink/[0.04]`                                                                                                     |
| Bar aksi massal          | `flex items-center gap-3.5 bg-surface text-foreground px-3.5 py-2.5`, tombol tindakannya tombol utama biasa _(diubah 24 September 2026, keputusan pemilik proyek: semula `border-t-2 border-ink bg-neutral-900 text-ground`, ramp tetap yang tidak mengikuti tema, membuat teks tak terbaca dan garis atas putih di tema gelap. Kini seluruhnya token tema tanpa garis atas; tombol Hapus tidak memakai varian `destructive` supaya warnanya sama dengan tombol lain)_ |
| Error (memblokir)        | `flex gap-2 border-2 border-accent-700 bg-accent-100 px-3 py-2.5 text-[13px] text-accent-800 dark:border-accent-500 dark:bg-accent-900 dark:text-accent-200` _(diubah 3 Oktober 2026, 4.5a: `border-accent` polos adalah abu-abu shadcn, bukan aksen -- jebakan §10; kelas mengikuti `FormErrorBox`, `resources/js/components/assets/child-items/form-parts.tsx`)_                                                                                                |
| Warning (lunak) _(diubah 24 September 2026, 3.3c)_ | `flex gap-2 border-y-2 border-warning-600 bg-warning-200 px-3 py-2.5 text-[13px] text-warning-800`, diawali ikon `TriangleAlert` 16px. Tema gelap: `dark:border-warning-500 dark:bg-warning-900 dark:text-warning-200` |
| Pita warning (selebar halaman) _(baris ditambah 24 September 2026, 3.3c)_ | `flex w-full items-center gap-2.5 border-y-2 border-warning-600 bg-warning-200 px-4 py-3 text-sm text-warning-800`, diawali ikon `TriangleAlert`; pakai `WarningBanner`. Tidak pernah memakai `bg-accent-100` (itu milik Error) |
| Panel penegas            | `flex gap-2 bg-surface px-3 py-2.5 text-[13px]`                                                                                                                                          |
| Kolom pencarian _(ditambah 20 Oktober 2026, issue #192, keputusan pemilik: bawaan SEMUA pencarian aplikasi)_ | `SearchField` (`resources/js/components/search-field.tsx`): satu baris, tinggi 44px di ponsel (36px desktop), tombol cari berupa ikon kaca pembesar 44×44px DI DALAM kolom di kanan (`aria-label` dari `lang`). Pencarian langsung (saring saat mengetik) memakai ikon yang sama tanpa tombol. Pemicu panel Filter berada di baris yang sama |
| Bilah pilihan Daftar Aset _(ditambah 20 Oktober 2026, issue #192)_ | Satu baris tanpa membungkus: jumlah terpilih (teks) + tombol ikon 44px (Printer, ArrowRightLeft, X) dengan `aria-label` dan `title` dari `lang`. Tetap token tema `bg-surface` seperti baris "Bar aksi massal" |
| Paginasi _(ditambah 20 Oktober 2026, issue #192)_ | `PaginationBar` (`resources/js/components/pagination-bar.tsx`): SATU baris `flex-nowrap` untuk semua daftar berhalaman. Kiri teks rentang ("1–25 dari 68 aset", `truncate`), kanan tombol ikon ChevronLeft/ChevronRight 44px di ponsel (`aria-label` dari `lang`), label teks dan "Halaman x dari y" hanya mulai md. Di ujung daftar tombol `aria-disabled`, bukan hilang. Catatan tambahan (mis. nilai buku Daftar Aset) berada di balik ikon info 44px yang membuka popover |
| Remah roti _(diubah 20 Oktober 2026, issue #192, keputusan pemilik)_ | SEMUA butir, termasuk halaman yang sedang dibuka, adalah tautan (butir terakhir ke URL halamannya sendiri, `aria-current="page"`); target sentuh 44px di ponsel. Tidak ada aturan sebelumnya yang menyatakan butir terakhir bukan tautan; perilaku lama hanya akibat komponen `BreadcrumbPage` (`<span>`) |
| Menu Aksi Detail Aset _(ditambah 20 Oktober 2026, issue #192, keputusan pemilik; hanya tata letak ponsel di bawah `lg`)_ | Tombol sekunder bergaris (`variant="outline"`, `min-h-11`) berlabel + ikon `ChevronDown`; isi menu `bg-popover rounded-none p-0 min-w-48 max-w-[calc(100vw-2rem)]`, `align="end"`, `collisionPadding={8}`. Butir `min-h-11 px-3 py-2 text-[13px]`, sorotan `hover:bg-ink/[0.07]` / `focus:bg-ink/[0.07]`; `outline-hidden` bawaan primitif DIGANTI `outline-none` dan garis fokus global dipulihkan pada `focus-visible:outline-2 outline-solid -outline-offset-2 outline-ring` (garis fokus tidak dihapus, §9). Butir nonaktif memakai `aria-disabled` (bukan `disabled` Radix, agar tetap difokus keyboard); alasan TERLIHAT di bawah label (bukan tooltip, bukan `sr-only`), label diredupkan `opacity-45` tanpa alasannya. Kelas bersama: `components/assets/asset-menu.tsx`. |
| Isian tanggal _(ditambah 21 Oktober 2026, issue #192, G-191, keputusan pemilik)_ | `DateField` (`resources/js/components/ui/date-field.tsx`) adalah SATU-SATUNYA isian tanggal; `<input type="date">` tidak dipakai (mengikuti locale peramban, bukan dd/mm/yyyy). Kolom teks bermasker (`inputMode="numeric"`, placeholder `dd/mm/yyyy`, hanya angka, `/` otomatis, tempelan ISO diterima) + tombol kalender 44px (`aria-haspopup="dialog"`, `aria-expanded`) yang membuka kisi di `Popover` (`role="dialog"` berlabel): minggu mulai Senin, tiap hari ber-`aria-label` tanggal panjang, `aria-selected` untuk terpilih, `aria-current="date"` untuk hari ini (WIB), hari di luar min/max `disabled`; keyboard panah (hari/pekan), PageUp/PageDown (bulan), Home/End (awal/akhir pekan), Enter/Space memilih, Esc menutup dan fokus kembali ke tombol kalender. Tanpa warna di luar ramp fondasi. Nilai ke induk: ISO bila lengkap dan sah, `''` bila kosong, teks mentah bila belum lengkap atau tidak sah. |
| Kontrol header Detail Aset (ponsel dan tablet kecil, <1024px; desktop >=1024px lihat kalimat terakhir) _(ditambah 21 Oktober 2026, issue #192, G-191; amandemen atas baris Menu Aksi)_ | **Susunan di bawah ini berlaku di bawah 1024px saja** (tablet = `md` berada DI DALAM kerangka ponsel); kerangka desktop >=1024px memakai susunan kluster di kalimat terakhir. Tombol Pindahkan, pemicu Aksi, dan badge status header memakai SATU kelas `headerControlClass` (`min-h-11 min-w-24`, `components/assets/asset-menu.tsx`): badge header berukuran 44px (amandemen atas badge Kanal 1 padat; badge `whitespace-normal`, tetap bukan tombol dan tanpa hover/kursor tunjuk). Nomor aset di header ponsel `truncate` dengan teks penuh di DOM dan `title` (menggantikan `break-all`). Grid `minmax(0,1fr)_auto`; pada `md` (tablet) kolom ketiga `auto` dan Aksi di baris 1 di sebelah Pindahkan. _Kerangka desktop (>=1024px, termasuk tablet mendatar; revisi 21 Oktober 2026, issue #196, G-191 butir 6):_ aksi sejajar nomor aset dalam satu kluster rata kanan, semua tombol satu tinggi (`desktopActionClass`, `h-11`), badge di bawah nama dan bukan bagian kluster. |
| Batas dialog _(diubah 21 Oktober 2026, issue #192, G-191)_ | `DialogContent` dasar: `w-[calc(100%-2rem)]` (bukan `100vw`, bukan `w-full` + `max-w`), `max-h-[calc(100dvh-2rem)]` (dvh, bukan `90vh`, yang salah di Chrome ponsel), `overflow-y-auto`, dan `grid-cols-[minmax(0,1fr)]` supaya isi tidak melebarkan kolom dan memunculkan gulir mendatar. Pemanggil hanya menambah lebar maksimum (`sm:max-w-*`); DILARANG menimpa dengan `max-w-full`, `max-h-[90vh]`, atau `overflow-y-auto`. |
| Kerangka dan galat daftar tertunda _(ditambah 21 Oktober 2026, issue #192, G-191)_ | Daftar yang barisnya dimuat tertunda (`Inertia::defer(..., rescue: true)`; Daftar Aset, Riwayat Pemindahan, Buku Perpindahan, Peminjaman Aktif) memakai SATU komponen `DeferredList` (`components/deferred-list.tsx`). **Kerangka:** blok berdenyut setinggi baris (`animate-pulse motion-reduce:animate-none`), `aria-busy="true"`, teks `sr-only` `deferred_list.loading`; jumlah baris = baris terakhir yang pernah tampil di layar itu, 5 pada muat pertama. Judul, kolom cari/formulir filter, pita, dan tombol header tetap tampil; tabel, paginasi, status kosong, dan kotak pilih semua hanya muncul setelah baris tiba. **Galat:** panel netral `bg-surface` (bukan merah penuh) dengan teks `deferred_list.failed` dan tombol Coba Lagi (44px) yang memuat ulang HANYA prop baris; filter di URL tetap. **Halaman kosong padahal total > 0:** pemberitahuan netral `deferred_list.out_of_range` + paginasi, bukan "belum ada" atau "tidak ada hasil". |
| Fokus (global)           | `focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent`                                                                              |
| Penunjuk & hover (global) _(baris ditambah 24 September 2026)_ | Semua yang bisa diklik memakai penunjuk tangan (`cursor: pointer`, aturan dasar di `app.css`); yang dinonaktifkan `cursor: not-allowed`. Setiap elemen yang bisa diklik wajib punya sorotan saat kursor di atasnya: tombol/baris menu tanpa isian `hover:bg-ink/[0.07]` (sama dengan tombol sekunder), tautan teks `hover:underline`, logo/avatar/tombol Scan `hover:opacity-80`, tombol utama memakai sorotan bawaannya (`hover:bg-primary/90`). Keputusan pemilik proyek 24 September 2026 |
| Baris ponsel (kartu)     | `relative flex flex-col gap-1.5 border-b border-[var(--color-divider)] pb-2.5 min-h-[44px]`. _Bentuk dua baris (19 Oktober 2026, issue #192):_ baris 1 = kotak centang 44px, foto 44px, blok nomor (mono) di atas nama, badge Kanal 1 di kanan; baris 2 = chip Kanal 2 ikon kompak (bila ada; amandemen §4 20 Oktober 2026) lalu `ruangan · nilai`. Tautan Detail Aset ada di NAMA (bukan nomor) dan areanya meluas ke seluruh baris (`after:absolute after:inset-0`); kotak centang dan foto `relative z-10`. Berlaku juga di tabel desktop |

---

## 6. Peta ke shadcn/ui

| Pola sistem            | Primitif                       | Penyesuaian wajib                                                                                                                          |
| ---------------------- | ------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------ |
| Badge Status (Kanal 1) | `Badge`                        | Varian baru `aktif` · `perhatian` · `terkunci` · `keluar`, dipilih dari tiga penanda perilaku, bukan nama status. **Hapus `rounded-full`** |
| Chip Kondisi (Kanal 2) | `Badge variant="outline"`      | Komponen terpisah bernama `ConditionChip` — jangan berbagi komponen dengan Kanal 1 (K-06)                                                  |
| Pita Draft (Kanal 3)   | `Alert`                        | Selebar halaman, bukan kartu. Tidak pernah dipakai untuk warning atau error                                                                |
| Indikator Tenant       | `DropdownMenu` + `Button`      | Tidak dapat diklik bila pengguna hanya punya satu tenant. Pindah tenant selalu lewat `AlertDialog` (N-02)                                  |
| Aksi Detail Aset (ponsel) _(ditambah 20 Oktober 2026, issue #192)_ | `DropdownMenu` + `Button` | Dipakai untuk aksi Detail Aset (menu Aksi, yang memuat butir Ubah Status sebagai butir pertama; dropdown pilihan status dihapus 20 Oktober 2026) HANYA di tata letak ponsel; desktop tetap tombol lebar tetap. `DropdownMenu` tidak boleh menghapus garis fokus (§9). Primitif `ui/dropdown-menu.tsx` tidak diubah (dipakai menu profil); penyesuaian lewat `className`. Dialog yang dibuka dari butir menu dirender sebagai saudara menu dan dibuka setelah menu menutup (`onCloseAutoFocus`), fokus kembali ke pemicu lewat `restoreFocusTo` |
| Tabel daftar           | `Table` + TanStack Table       | Pilih-banyak, urutan kolom, filter tersimpan. **Tanpa ubah nilai langsung di sel** — perubahan hanya lewat transaksi resmi (BR-19)         |
| Skeleton daftar        | `Skeleton`                     | Sejumlah baris terakhir yang diketahui, bukan jumlah tetap                                                                                 |
| Filter                 | `Popover` + `SearchableSelect` | Filter Ruangan: `Popover` + pencarian buatan sendiri `SearchableSelect` (`ui/searchable-select.tsx`), tanpa `Command`/`cmdk`, karena jumlahnya besar. Kategori tiga level dan filter lain: masih `<select>` bawaan sampai dikerjakan (keadaan 30 September 2026) |
| Form & validasi        | `Form` (react-hook-form + zod) | Skema zod adalah tempat BR-14 (rentang 1950–hari ini) ditegakkan di sisi klien; server tetap menegakkan ulang                              |

---

## 7. Tabel & tampilan ponsel

Urutan informasi pada **kartu ponsel dikunci**, sama di seluruh sistem, supaya mata petugas tidak perlu mencari ulang tiap layar:

```
nomor aset (mono, kecil) → nama → Kanal 1 → Kanal 2 → ruangan dan nilai
```

Kolom yang dibuang saat layar menyempit, **berurutan**: nilai buku → divisi → kategori.
Nomor aset, nama, Kanal 1, dan Kanal 2 **tidak pernah** dibuang. Pada kartu ponsel dua baris, Kanal 1 (badge) di baris pertama dan Kanal 2 (chip ikon kompak, amandemen §4 20 Oktober 2026) di baris kedua bersama `ruangan · nilai`; chip tidak di baris badge. Badge boleh membungkus ke beberapa baris dan menyusut (maks. 45% lebar baris); kartu tidak pernah meluap menyamping.

Tabel di ponsel menjadi **kartu vertikal**, tidak pernah tabel yang di-scroll menyamping.

---

## 8. Aturan state (S-01…S-05)

| No       | Aturan                                                                                                                                    |
| -------- | ----------------------------------------------------------------------------------------------------------------------------------------- |
| **S-01** | Terkunci karena **aturan bisnis** → ditampilkan nonaktif **beserta alasannya**. Terkunci karena **wewenang** → tidak dirender sama sekali |
| **S-02** | Setiap empty state menyebut langkah berikutnya. Tidak pernah hanya "Tidak ada data"                                                       |
| **S-03** | Warning tidak pernah memblokir; error selalu memblokir. Bentuk visualnya wajib berbeda _(diperjelas 24 September 2026, 3.3c)_: warning = amber + ikon segitiga + garis tebal atas-bawah; error = kotak `border-2` aksen. Warning tidak pernah memakai ramp aksen |
| **S-04** | Screen append-only (C13 Riwayat Status Komponen, C14, E06, F01, K02) tidak punya tombol ubah maupun hapus dalam keadaan apa pun                                        |
| **S-05** | Loading tidak pernah menyembunyikan indikator tenant aktif                                                                                |

### Tujuh pola state

| Pola  | Dipakai oleh           | Yang membedakannya                                                                                                                   |
| ----- | ---------------------- | ------------------------------------------------------------------------------------------------------------------------------------ |
| ST-P1 | Daftar / tabel         | Dua macam empty (belum ada data vs hasil filter kosong); loading berupa skeleton baris; warning berbentuk pita di atas tabel         |
| ST-P2 | Form / wizard          | Error dua tingkat: per field dan ringkasan di atas form yang menaut ke field bermasalah. Tombol simpan terkunci selama proses        |
| ST-P3 | Scan / kamera          | Izin kamera ditolak selalu punya jalan keluar berupa masukan manual. Umpan balik getar dan suara tiap scan berhasil                  |
| ST-P4 | Detail                 | Header dimuat lebih dulu, tab menyusul. Aksi terhalang `mengunci_transaksi` ditampilkan nonaktif beserta alasan, tidak disembunyikan |
| ST-P5 | Dokumen cetak & unggah | Tombol unggah terkunci selama dokumen belum dicetak; dokumen final tidak dapat diganti. Tidak ada layar tanda tangan (K-09)          |
| ST-P6 | Proses massal          | Daftar baris yang akan dilewati ditampilkan **sebelum** proses dijalankan. Gagal berarti tidak ada perubahan separuh jalan           |
| ST-P7 | Portal Vendor          | Tanpa navigasi aplikasi. Tiga error khusus wajib: token kedaluwarsa, sesi sudah ditutup, aset di luar PO. _(Ditambah 12 November 2026, checkpoint 6.8c: pola layar kerja vendor SCR-H02/H03/H04/H06: kolom tunggal 360 px tanpa pinggiran/bayangan kartu di bawah `sm`; semua aksi minimal 44 x 44 px, nonaktif memakai `aria-disabled` + alasan terlihat; panel netral `bg-surface` untuk status dan galat (tanpa warna sukses, tanpa amber untuk URGENT); dialog konfirmasi memakai `<dialog>` bawaan, bukan Radix/toast (CSP portal); tanpa pratinjau `blob:`/`data:`; teks hanya dari grup `portal`.)_ |

### Linimasa append-only (bentuk wajib untuk S-04)

Tidak ada tombol pada baris linimasa — tidak ada ikon pensil, tidak ada menu tiga titik. Koreksi selalu berupa **baris baru**, bukan penyuntingan baris lama (BR-20, BR-102, BR-143).

---

## 9. Aksesibilitas — WCAG 2.2 AA

Diperiksa **saat komponen dibuat**, bukan setelah screen selesai.

| Hal                              | Ketentuan                                                                                                                                                                                 |
| -------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Kontras teks                     | Teks seukuran paragraf berwarna aksen memakai `--color-accent-700` (≥4.5:1 di atas ground). Aksen murni hanya untuk isian tombol, ikon, dan teks besar                                    |
| Warna bukan satu-satunya penanda | Badge status membawa teks; chip kondisi membawa ikon; indikator tenant membawa kode dua huruf; warning membawa ikon segitiga dan garis tebal atas-bawah. Sistem tetap terbaca saat dicetak hitam putih dan bagi pengguna buta warna                 |
| Fokus keyboard                   | `:focus-visible` 2px aksen dengan offset 2px, **tidak pernah dihapus**. Wizard memindahkan fokus ke judul langkah baru; dialog mengunci fokus dan mengembalikannya ke pemicu saat ditutup |
| Target sentuh                    | Minimum 44×44px pada seluruh aksi di ponsel, termasuk kotak centang SCR-I09 dan tombol scan berulang SCR-I05                                                                              |
| Pesan galat                      | Field bermasalah memakai `aria-invalid` dan `aria-describedby`. Ringkasan galat di atas form berupa daftar tautan ke masing-masing field                                                  |
| Perubahan tanpa muat ulang       | Penghitung scan, hasil crosscheck, dan notifikasi hasil aksi diumumkan lewat `aria-live="polite"`; galat yang memblokir lewat `aria-live="assertive"`                                     |


**Meredupkan teks (ditambah 3 Oktober 2026, 4.5a).** Teks yang diredupkan memakai `text-foreground/70` (≈5,8:1 terang, ≈7,9:1 gelap), **tidak pernah** `opacity-*` pada seluruh elemen: `opacity` ikut meredupkan garis dan ikon sampai di bawah AA. Pengecualian yang ada hanya tombol `aria-disabled` (`opacity-45`), karena tombol nonaktif dikecualikan dari syarat kontras (WCAG 1.4.3).

**Status hanya-baca di dialog (ditambah 3 Oktober 2026, 4.5b).** Status komponen yang hanya tampil di dialog Ubah (SCR-C13) tidak memakai `opacity-*`; sifat hanya-bacanya dibawa latar `bg-surface` dan petunjuk teks ("Gunakan Ubah Status untuk mengubahnya").

**Pengecualian cincin fokus di atas lapisan gelap penuh (ditambah 3 Oktober 2026, issue #134).** Garis fokus global `:focus-visible` (`var(--ring)`) tidak terbaca di atas lapisan gelap penuh seperti dialog zoom foto: cincin aksen di tema terang ±2,9:1, di bawah 3:1. Di dalam dialog zoom foto (`photo-zoom-dialog.tsx`) tema terang memakai garis fokus terang (`focus-visible:outline-background`, 2px, offset 2px); tema gelap tetap memakai cincin global (`dark:focus-visible:outline-ring`). Aturan "fokus tidak pernah dihapus" tetap berlaku.

### Utang yang diketahui

`styles.css` mendefinisikan `.text-muted` sebagai `color-mix(in srgb, var(--color-text) 55%, transparent)` — di atas ground menghasilkan ≈3.6:1, **di bawah AA** untuk label 11–12px. `DESIGN_HISTORY.md` §4 mencatat ini sudah di-override lokal ke `--color-neutral-700` (`#605d5d`, ≈5.3:1).

Perbaikan yang benar ada di design system, sekali untuk semua. Sampai itu terjadi, **override lokal wajib dipakai** di setiap tempat `.text-muted` dipakai pada teks kecil.

---

## 10. Penerapan di kode — `resources/css/app.css`

**Sudah diterapkan 9 September 2026** (ROADMAP 1.4).

| Fondasi                  | Token di `app.css`                                                                                        |
| ------------------------ | --------------------------------------------------------------------------------------------------------- |
| Ground / Surface / Ink   | `--ground` · `--surface` · `--ink`, dipetakan ke `--background` / `--card` / `--foreground`                  |
| Aksen `#ec3013`          | `--primary` (**bukan** `--accent`)                                                                          |
| Radius 0                 | seluruh `--radius*` dipaksa `0px`                                                                           |
| Archivo                  | `--font-sans`, dimuat lewat `bunny('Archivo', { weights: [400, 600, 800] })` di `vite.config.ts`             |
| Empat ramp _(diubah 24 September 2026, 3.3c)_ | `--color-neutral-*`, `--color-accent-*`, `--color-accent2-*`, `--color-warning-*` (100–900) |
| Warna tenant             | `--color-tenant-sy` · `-jp` · `-ag`                                                                         |
| Skala tipografi          | `--text-h1` … `--text-kicker`                                                                               |
| Elevasi                  | `--shadow-sm` · `-md` · `-lg`                                                                               |
| Fokus 2px aksen          | `:focus-visible` di `@layer base`                                                                           |

> **Jebakan penamaan.** `accent` milik shadcn/ui berarti **permukaan hover yang lembut**, bukan warna merek. Aksen merek Modernist dipetakan ke `primary`. Jangan tertukar saat menulis komponen.

### Utang kontras — tertutup

`.text-muted` pada fondasi asli bernilai ink 55% (≈3.6:1). Di `app.css`, `--muted-foreground` memakai `neutral-700` (`#605d5d`, ≈5.3:1) pada tema terang dan `neutral-400` (`#bab6b6`, ≈7.4:1) pada tema gelap. Keduanya memenuhi AA untuk label 11–12px.

### Tema gelap

> **Warning di tema gelap** _(ditambah 24 September 2026, 3.3c)_: latar `warning-900`, teks dan ikon `warning-200` (11,53:1), garis `warning-500` (5,63:1 terhadap ground gelap). Ramp peringatan mutlak, jadi hanya step yang berpindah — sama dengan aturan ramp mutlak di ADR-0009. Ikut menunggu peninjauan di layar bersama ADR-0009.

Fondasi asli **tidak** memuat palet gelap, dan UI Blueprint tidak menyebutnya sama sekali. Blok `.dark` di `app.css` adalah **turunan** dari palet terang menurut lima aturan tetap — lihat [ADR-0009](../adr/0009-palet-tema-gelap-turunan.md), berstatus _Proposed_, menunggu ditinjau di layar.

> **Tombol utama di tema gelap** _(ditambah 24 September 2026, keputusan pemilik proyek)_: teks tombol utama tetap terang seperti tema terang. Karena accent-500 + teks terang hanya ≈2,8:1, latar tombol utama tema gelap memakai accent-600 (`#dd2b0f`, ≈4,2:1 — lebih tinggi dari tombol tema terang ≈3,8:1). Aksen sebagai warna teks dan garis fokus tetap accent-500 (aturan 4).

---

## Referensi

- `docs/design/DESIGN_HISTORY.md` §4 — alasan di balik tiap keputusan fondasi
- `docs/design/DASHBOARD_BLOCK_MAPPING.md` — komposisi dashboard per role
- `docs/requirement/UI_Blueprint_Inventaris_v9_5_UIB_v1_1.docx` — K-01…K-10, N-01…N-05, S-01…S-05, ST-P1…ST-P7, RP-01…RP-04
