# Sistem Inventaris Aset Paroki St. Yakobus

Sistem pencatatan aset untuk Paroki St. Yakobus, menggantikan pencatatan Excel manual
dengan pencatatan berjenjang, penelusuran riwayat, audit lewat QR, dan penyusutan
otomatis.

Melayani tiga tenant dalam satu basis data: **Paroki SY**, **Kapel JP**, dan **Stasi AG**.
Satu sesi selalu terikat pada satu tenant aktif; tidak ada tampilan gabungan lintas tenant.

## Teknologi

| Lapisan | Pilihan |
| --- | --- |
| Backend | Laravel 13, PHP 8.3 |
| Basis data | MySQL 8.4 ([ADR-0006](docs/adr/0006-mysql-database-engine.md)) |
| Frontend | React + Inertia + shadcn/ui |
| Bundler | Vite, lewat `vite-plus` (`vp`) |
| Test | Pest untuk PHP, Vitest untuk frontend |

## Mulai dari mana

Baca berurutan:

1. [`CLAUDE.md`](CLAUDE.md) — orientasi cepat, konvensi kerja, dan status proyek
2. [`docs/INDEX.md`](docs/INDEX.md) — peta dokumen dan urutan prioritas sumber kebenaran
3. [`ROADMAP.md`](ROADMAP.md) — fase pengembangan dan checkpoint yang sedang berjalan

Keputusan arsitektur yang sudah final ada di [`docs/adr/`](docs/adr/) dan **tidak dibuka
ulang** hanya karena implementasi jadi lebih mudah dengan pendekatan lain. Bila menemukan
pertentangan antar dokumen, laporkan konfliknya lebih dulu — jangan memilih salah satu
secara diam-diam.

## Menyiapkan lingkungan pengembangan

```bash
composer setup
```

Perintah itu memasang dependensi, menyalin `.env`, membuat kunci aplikasi, menjalankan
migrasi, dan membangun aset frontend.

Isi data awal — 3 tenant, 7 role, dan matriks kewenangannya:

```bash
php artisan db:seed
```

Akun untuk masuk **tidak** ikut dibuat: sistem ini tidak punya pendaftaran publik, dan
seluruh akun dibuat oleh Admin (FR-21). Untuk pengembangan lokal, buat admin pertama
dengan seeder terpisah:

```bash
php artisan db:seed --class=DevUserSeeder
```

Seeder itu menolak berjalan di luar lingkungan lokal.

## Menjalankan

```bash
composer dev
```

Menyalakan server aplikasi, pekerja antrean, dan Vite sekaligus.

## Pemeriksaan sebelum commit

```bash
vendor/bin/pint --dirty --format agent   # gaya kode PHP
vendor/bin/phpstan analyse               # analisis statis
php artisan test                         # test PHP
npm run test                             # test frontend
npm run build                            # build produksi
```

Atau sekaligus lewat `composer ci:check`.

## Lisensi

Perangkat lunak internal Paroki St. Yakobus. Tidak untuk disebarkan ulang.
