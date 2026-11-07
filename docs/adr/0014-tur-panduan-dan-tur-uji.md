# ADR-0014: Tur Panduan (driver.js) dan Tur Uji per Pengerjaan

- **Status**: Accepted (keputusan pemilik proyek 5 November 2026; kerangka dan tur pengenalan pertama dikerjakan di H.1, issue #255)
- **Terkait**: [ADR-0010](0010-bahasa-antarmuka-dan-lokalisasi.md) (teks antarmuka bahasa Indonesia lewat `lang/`), [ADR-0003](0003-laravel-native-tenant-rbac.md) (kapabilitas, bukan peran), ROADMAP G-300 dan butir G berikutnya di §20D (jalur H)
- **Sumber**: Keputusan pemilik proyek 5 November 2026 atas prototipe H.0 (issue #250, branch `spike/250-prototipe-driverjs`, commit c388388, tidak dimerge; uji peramban pemilik lulus). Fitur ini TIDAK ada di PRD/MRD dan tidak menambah FR/BR.

## Context

Petugas paroki bukan orang teknis dan mengerjakan alur inti yang jarang (memindahkan aset, mencatat aset, meminjamkan) tanpa pelatihan tatap muka. Pemilik juga menjalankan uji asap peramban manual setiap checkpoint berlayar; daftar ujinya selama ini prosa di ROADMAP yang cepat usang. Dua kebutuhan itu dijawab dengan satu mekanisme sorotan layar:

1. **Tur pengenalan**: penuntun langkah demi langkah di layar tempat petugas berada, dimulai petugas sendiri lewat tombol Bantuan.
2. **Tur uji**: panel daftar periksa untuk penguji (hanya Admin), tombol "Tunjukkan" yang menyorot elemen langkah uji.

Pembatasan lama tetap berlaku: teks antarmuka bahasa Indonesia dari `lang/` (ADR-0010), kewenangan lewat kapabilitas tenant aktif (ADR-0003), tanpa warna di luar empat ramp fondasi, dan grup teks `ui` (`lang/id/ui.php`) dikirim ke SEMUA peran di setiap request (`HandleInertiaRequests`), sehingga isi tur tidak boleh ditaruh di sana.

## Decision

| # | Hal | Keputusan |
| - | --- | --- |
| 1 | Pustaka | **driver.js** (MIT, 1.10.x), dimuat MALAS: hanya lewat `resources/js/lib/tour/load-driver.ts` (impor dinamis `driver.js`, `driver.js/dist/driver.css`, skin `resources/css/tour.css`) di penangan klik tombol Bantuan. Chunk 27,67 kB (7,98 kB gzip) tidak ikut bundel entri. Penjaga statis menolak impor statis |
| 2 | Definisi tur | **Dua berkas per tur**: STRUKTUR di `resources/tours/{intro,test}/{id}.php` (rute, kapabilitas, id langkah, sasaran) dan TEKS di `lang/id/tours/{intro,test}/{id}.php` lewat kunci turunan id (`title`, `steps.{id}.title`, `steps.{id}.body`). Teks tur TIDAK boleh masuk `lang/id/ui.php` ataupun prop `translations`. Skema versi 1 dijaga `App\Support\Help\TourSchema`; kunci struktur dan lang dijaga dua arah oleh test |
| 3 | Gerbang di server | Tur pengenalan dibatasi **hanya lewat kapabilitas** tenant aktif (`AbilityResolver`), per tur dan per langkah, di `App\Support\Help\TourGate`. Prop bersama `help.intro` (`[{id, title}]` untuk NAMA RUTE sekarang) hanya ada bila ada paling sedikit satu tur yang terlihat; isi tur diminta klien lewat `GET help/tours/{tour}` (JSON baca-saja; 404 untuk id tak dikenal atau tur yang tidak terlihat pengguna, bukan 403). Tanpa query tambahan per halaman. Klien tidak punya pemeriksaan peran |
| 4 | Sasaran | Hanya atribut literal `data-tour="{area}.{layar}.{elemen}"` (huruf kecil-kebab, pola `^[a-z0-9-]+(\.[a-z0-9-]+){1,3}$`), bukan kelas CSS atau `data-testid`. Sasaran per kerangka `{desktop, mobile}` lewat `useIsMobileShell()`. Langkah yang elemennya tidak ada di DOM dilewati; nol langkah = tur tidak dimulai dan diumumkan lewat `aria-live` |
| 5 | Tanpa penyimpanan | Tidak ada tabel, kolom, atau penyimpanan status tur ("sudah dilihat" dan sejenisnya). Tanpa pemicu otomatis: tur hanya mulai saat tombol Bantuan ditekan. Tanpa migrasi |
| 6 | Tombol Bantuan | Di bilah atas desktop (kluster kanan, sebelum menu profil) dan header ponsel (kanan). **Tidak dirender sama sekali** di layar tanpa tur (kunci `help` tidak dikirim). Satu tur = tombol langsung; lebih dari satu = `DropdownMenu` yang memulai tur lewat `useDeferredMenuAction` |
| 7 | Langkah tidak masuk dialog/menu terbuka | Tur menyorot pemicu (tombol, tab, kluster aksi), bukan isi dialog atau menu yang terbuka (Radix `FocusScope` dan `pointer-events` modal); isi dialog dijelaskan di teks. Dilonggarkan hanya bila terbukti dengan kode tur tanpa mengubah `components/ui/dialog.tsx` |
| 8 | Perilaku dan aksesibilitas | `disableActiveInteraction`, `overlayClickBehavior: 'close'`; semua teks tombol driver.js dari lang (bawaannya Inggris); judul dan isi di-escape; `animate`/`smoothScroll` mati bila `prefers-reduced-motion`; tur berhenti bila navigasi Inertia mengubah komponen atau jalur URL (dengarkan `start` DAN `navigate`: tombol Kembali peramban hanya memicu `navigate`), kerangka berganti melewati 1024 px, atau komponen dilepas; kunjungan sebagian (reload, polling, prop tertunda, perubahan query) TIDAK mematikan tur; fokus dikembalikan ke tombol Bantuan lewat `queueMicrotask` (driver.js memulihkan fokus sesudah `onDestroyed` ke elemen yang sudah dilepas); gulir `<main>` menyegarkan sorotan lewat `refresh()` |
| 9 | Tema | Skin `.driver-popover.yakobus-tour` (radius 0, garis 2px `var(--foreground)`, tanpa bayangan, tombol utama `--primary`, 44 px di ponsel) hanya dari token fondasi; overlay memakai variabel eksplisit `--tour-overlay` di `app.css` (neutral-900, gelap di kedua tema). Tanpa warna sukses |
| 10 | Tur uji (DIPUTUSKAN, BELUM DIBANGUN; H.2) | Panel daftar periksa hanya untuk **Admin** dan hanya bila `config('inventory.test_tours')` aktif (bawaan: `local` dan `staging`); selain itu 404 dan isinya tidak pernah dikirim ke peran lain. Hasil uji TIDAK disimpan di database: centang lokal di peramban, hasil resmi dilaporkan lewat chat. Berkas tur uji menggantikan daftar uji asap prosa di ROADMAP dan berstatus `archived` saat Gate fase ditandatangani |
| 11 | Catatan Perubahan (DIPUTUSKAN, BELUM DIBANGUN; H.3) | Halaman `help/changelog` diturunkan dari berkas tur uji yang sama (tanpa sumber ketiga), gerbang sama dengan tur uji, tautan di menu profil desktop dan drawer ponsel (bukan grup menu ke-14). **Kode layar BELUM ditetapkan:** keputusan 5 November 2026 menyebut SCR-A10, tetapi SCR-A10 di UI Blueprint sudah Konfirmasi Kata Sandi; bentrok itu dicatat sebagai **C47 (OPEN)** di `docs/CONTEXT_VALIDATION_CONFLICTS.md` dan kode baru (mis. SCR-A11) ditetapkan bersama pemilik di H.3 |

## Consequences

- Satu dependensi npm baru (`driver.js`), disetujui pemilik. Beralih pustaka (mis. react-joyride) wajib dilaporkan ulang ke pemilik; persetujuan dependensi tidak otomatis.
- `HandleInertiaRequests::share()` bertambah satu kunci bersyarat (`help`) untuk setiap request halaman bertenant. Biayanya baca berkas tur (OPcache) dan memanfaatkan memo kapabilitas request yang sama; tidak ada query tambahan (dijaga test). Prop bersama bersyarat ini menumpuk antar request di app test yang sama (`Inertia::flushShared()`), bukan di produksi.
- Setiap tur punya dua berkas yang harus selalu berpasangan; kerusakan merah di CI (`TourFilesGuardTest`: G1 skema, G2 kontrol positif validator, G3 sasaran `data-tour` literal dua arah, G4 kunci `capability`, G6 pasangan kunci). Di runtime katalog melewati berkas tur yang tidak berpasangan atau bentuknya salah, dan berkas yang GAGAL DIMUAT (galat sintaks atau melempar saat `require`) dilewati dan dilaporkan lewat `report()`, supaya satu berkas tur tidak menjadi 500 di setiap halaman bertenant (katalog dibaca di setiap request halaman). Kerusakan tetap merah di CI.
- Mengubah/memindah/menghapus elemen bertanda `data-tour` tanpa memperbarui berkas tur merah di CI.
- jsdom TIDAK membuktikan fokus Radix, `pointer-events`, tampilan nyata, atau keluaran pembaca layar; itu masuk daftar uji asap peramban pemilik.
- Nomor ADR melompati 0013 karena 0013 dipesan untuk Akses Vendor (6.7-dok, G-198); [ADR-0013](0013-akses-vendor.md) kini Accepted (6 November 2026). Portal Vendor tidak memakai middleware Inertia aplikasi, jadi prop `help` tidak pernah dikirim ke portal dan tombol Bantuan tidak dirender di sana (ADR-0013 butir 12).
- Prop bersama bersyarat `help` menumpuk antar request hanya di app test yang sama (`Inertia::flushShared()`). Bila kelak memakai Octane atau worker berumur panjang, verifikasi ulang perilaku `Inertia::share` dan kunci bersyarat ini.
- Keputusan 10 dan 11 adalah arah yang disetujui; kodenya dikerjakan di H.2 dan H.3 dan ADR ini tidak dibuka lagi untuk itu.

## Alternatif yang ditolak

| Alternatif | Alasan ditolak |
| --- | --- |
| react-joyride 3.2.0 (MIT) | Cadangan bila prototipe gagal; prototipe lulus, jadi tidak perlu dependensi React-spesifik yang lebih berat |
| shepherd.js, intro.js | AGPL-3.0: kewajiban lisensi yang tidak dikehendaki |
| onborda | Membutuhkan Next.js |
| @reactour/tour | Tidak dipilih (tidak ada keunggulan atas driver.js untuk kebutuhan ini) |
| Teks tur di `lang/id/ui.php` | Grup `ui` dikirim ke semua peran di setiap request; teks tur uji bocor ke peran non-Admin |
| Satu berkas tur (struktur dan teks bersama) | Teks Indonesia di luar `lang/` melanggar ADR-0010; dua berkas dipilih, dengan penjaga kunci dua arah |
| Menyimpan status "sudah dilihat" atau hasil uji di database | Menambah migrasi dan tabel untuk kebutuhan yang tidak diminta; centang lokal dan laporan lewat chat cukup |
