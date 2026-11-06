# ADR-0010: Bahasa Antarmuka Indonesia lewat Berkas `lang/`

- **Status**: Accepted
- **Terkait**: ROADMAP §7 2.2 (Authentication), §21 (Definition of Done), CLAUDE.md §Konvensi Coding
- **Sumber**: Keputusan eksplisit user (10 September 2026), pada awal checkpoint 2.5

## Context

Checkpoint 2.5 adalah checkpoint pertama yang menghasilkan layar. Sampai 2.4 seluruh
pekerjaan ada di sisi server, jadi pertanyaan "teks yang dilihat pengguna ditulis dalam
bahasa apa, dan disimpan di mana" belum pernah perlu dijawab.

`CLAUDE.md` §Konvensi Coding mengatur bahasa komentar dan pesan pengecualian (Indonesia)
serta nama kelas, method, dan variabel (Inggris). Ia **tidak** menyebut teks antarmuka.
Tidak ada PRD, UI Blueprint, maupun ADR lain yang menyebutnya.

Sementara itu layar bawaan `laravel/react-starter-kit` seluruhnya berbahasa Inggris,
dengan teks ditulis langsung di dalam komponen React ("Log in", "Email address",
"Remember me"). Penggunanya adalah petugas sekretariat, tim inventaris, dan romo di
Paroki St. Yakobus — bahasa kerja sehari-hari mereka Indonesia.

Pertanyaan ini kecil bila hanya menyangkut satu layar, dan besar bila tidak dijawab:
pola yang dipakai di SCR-A01 akan ditiru oleh sekitar empat puluh layar sesudahnya, dan
mengubahnya kelak berarti menyentuh semuanya sekaligus.

## Decision

**Teks antarmuka ditulis dalam bahasa Indonesia, dan sumbernya berkas `lang/id/`.**

Tidak ada teks Indonesia yang ditulis langsung di dalam komponen React.

### Susunan berkas

| Berkas | Isi |
| --- | --- |
| `lang/id/auth.php` | Pesan autentikasi. Menimpa bawaan framework, plus kunci `inactive` milik aplikasi ini |
| `lang/id/validation.php` | Pesan validasi. **Sengaja tidak lengkap** — lihat di bawah |
| `lang/id/ui.php` | Teks statis antarmuka, disusun per layar mengikuti kode SCR |

`APP_LOCALE=id` dengan `APP_FALLBACK_LOCALE=en`. Nilai yang sama dipatok di `phpunit.xml`
supaya hasil test tidak bergantung pada ada atau tidaknya `.env` di mesin yang menjalankan.

### Jembatan ke React

`HandleInertiaRequests::share()` mengirim dua prop bersama: `locale` dan `translations`.
`translations` berisi **grup `ui` saja**, bukan seluruh isi `lang/id/`.

Komponen membacanya lewat `useTranslation()` di `resources/js/lib/translations.ts` —
sekitar 45 baris, tanpa paket npm baru. Helper itu menelusuri jalur bertitik
(`login.submit`) dan mengganti placeholder gaya Laravel (`:seconds`).

Judul dan deskripsi layar auth diberikan sebagai **kunci**, bukan teks jadi, karena objek
`Login.layout` statis dievaluasi saat modul dimuat dan tidak dapat memanggil hook.
`AuthLayout` yang menerjemahkannya.

## Alternatif yang ditolak

| Alternatif | Alasan ditolak |
| --- | --- |
| Teks Indonesia langsung di komponen | Pola ini akan ditiru ±40 layar; memindahkannya kelak berarti menyentuh semuanya sekaligus |
| Paket i18n pihak ketiga (`laravel-vue-i18n` dan sejenisnya) | Menambah dependensi untuk kebutuhan yang belum ada. Sistem ini satu bahasa; tidak ada rencana dwibahasa |
| Biarkan Inggris, terjemahkan massal nanti | "Nanti" tidak dijadwalkan di ROADMAP mana pun, dan utangnya bertambah tiap checkpoint |

## Consequences

- **`validation.php` sengaja sebagian.** Hanya aturan yang benar-benar dipakai yang
  diterjemahkan; sisanya jatuh ke berkas bawaan framework lewat `APP_FALLBACK_LOCALE=en`.
  Terjemahan ditambahkan saat aturannya mulai dipakai, bukan sebelumnya. Akibatnya, sebuah
  aturan validasi baru yang lupa diterjemahkan akan muncul dalam bahasa Inggris di layar,
  bukan sebagai galat — periksa ini saat meninjau layar baru.
- **Muatan tiap request bertambah sebesar grup `ui`.** Sekarang kecil. Bila kelak grup itu
  tumbuh mengikuti seluruh sistem, pecah menjadi beberapa grup dan kirim hanya yang
  diperlukan layar yang sedang dirender — jangan biarkan satu grup membesar tanpa batas.
- **Kunci yang tidak ditemukan dikembalikan apa adanya.** Kunci yang bocor ke layar
  langsung terlihat saat ditinjau; ruang kosong akan menyamar sebagai desain yang memang
  begitu. Sifat ini juga membuat layar auth lain yang belum diterjemahkan tetap
  menampilkan teks Inggrisnya sendiri, bukan kosong.
- **Nama kelas, method, variabel, dan pesan commit tetap bahasa Inggris.** ADR ini hanya
  mengatur teks yang dibaca pengguna.
- **Perluasan 6 November 2026 ([ADR-0013](0013-akses-vendor.md) butir 13, G-201):** teks Portal
  Vendor berada di berkas baru `lang/id/portal.php`. Halaman portal memakai middleware Inertia
  sendiri yang hanya mengirim prop bersama `locale` dan `translations` berisi **grup `portal`**;
  grup `ui` TIDAK dikirim ke portal, dan grup `portal` TIDAK dikirim ke aplikasi utama.
  `useTranslation()` dipakai apa adanya. Keputusan inti ADR ini tidak berubah.
- Layar auth selain SCR-A01 (lupa kata sandi, atur ulang kata sandi, konfirmasi kata
  sandi) **belum** diterjemahkan. Keduanya di luar cakupan checkpoint 2.5; dikerjakan saat
  checkpoint yang memilikinya tiba.

## Referensi

- `lang/id/ui.php` — susunan kunci per layar
- `resources/js/lib/translations.ts` — helper `useTranslation()`
- `app/Http/Middleware/HandleInertiaRequests.php` — titik pengiriman prop
