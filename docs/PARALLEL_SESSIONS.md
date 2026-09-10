# Bekerja dengan Beberapa Sesi Claude Sekaligus

**Ditulis:** 10 September 2026 · **Berlaku:** selama lebih dari satu sesi Claude dijalankan pada repositori ini

Dokumen ini mengatur satu hal saja: siapa boleh menyentuh git, dan kapan. Konvensi coding
ada di `CLAUDE.md`; alur kerja per perubahan ada di `CLAUDE.md` §Cara Kerja. Yang di bawah
ini menambahkan aturan yang hanya berlaku saat sesi berjalan paralel.

---

## Masalahnya

Beberapa sesi Claude yang berjalan bersamaan **tidak** mendapat salinan repositori
masing-masing. Semuanya bekerja pada satu folder yang sama di komputer pemilik proyek.

| Yang dipakai bersama | Akibat bila dua sesi bekerja bersamaan |
| --- | --- |
| Satu working tree | Sesi kedua menimpa berkas sesi pertama tanpa peringatan |
| Satu `HEAD` | `git checkout` di satu sesi memindahkan branch sesi lain di tengah pekerjaan |
| Satu `.git/index` | Lock bentrok: `.git/index.lock` tertinggal, seluruh perintah git berikutnya gagal |
| Satu berkas register (`docs/design/AUDIT_UIB.md`) | Dua sesi menulis berurutan, catatan salah satu hilang |

Sesi tidak saling melihat. Tidak ada memori bersama antar sesi. Satu-satunya jalur
penyampaian keadaan antar sesi adalah berkas di dalam repositori ini.

Kejadian nyata, 10 September 2026: `.git/index.lock` tertinggal dari sesi paralel dan
menyumbat seluruh perintah git sampai dihapus manual.

---

## Aturan

### 1. Satu sesi memegang giliran git

Pada satu waktu, hanya **satu** sesi yang boleh menjalankan `git add`, `git commit`,
`git checkout`, `git switch`, `git merge`, `git rebase`, atau `git pull`.

Sesi lain tetap boleh bekerja penuh: membaca berkas, mengekstrak dokumen, menganalisis,
menyusun rencana, menulis berkas baru yang belum terlacak. Yang dilarang hanya perintah git
yang mengubah keadaan.

Pemilik proyek yang menentukan sesi mana memegang giliran.

### 2. Periksa sebelum menyentuh git

Sebelum perintah git pertama dalam satu giliran, jalankan keduanya dan baca hasilnya:

```
git status --short
git rev-parse --abbrev-ref HEAD
```

Bila ada berkas menggantung yang bukan milik pekerjaan sesi ini, **berhenti dan tanyakan**.
Berkas itu kemungkinan milik sesi lain yang belum selesai.

### 3. Jangan memindahkan `HEAD` milik sesi lain

`git checkout` dan `git switch` mengubah branch untuk semua sesi sekaligus. Jangan
menjalankannya kecuali sedang memegang giliran dan sudah memastikan tidak ada pekerjaan
menggantung milik sesi lain.

### 4. Jangan pernah `git add -A` atau `git add .`

Sebut path secara eksplisit:

```
git add docs/design/AUDIT_UIB.md docs/design/UIB_COVERAGE.md
```

Alasannya bukan kerapian. `git add -A` menyapu seluruh berkas belum terlacak di working
tree — termasuk pekerjaan sesi lain yang belum di-commit — dan memasukkannya ke commit yang
sama sekali bukan tempatnya.

### 5. Tutup giliran dengan jelas

Selesai commit, laporkan ke pemilik proyek bahwa giliran selesai. Sesi berikutnya memulai
gilirannya dari `git status` yang bersih.

---

## Bila `.git/index.lock` tertinggal

Gejalanya: perintah git gagal dengan `Unable to create '.git/index.lock': File exists`
atau `cannot lock ref 'HEAD'`.

Jangan langsung menghapus. Periksa umurnya lebih dulu:

```
stat -c '%y %s' .git/index.lock
```

- **Berukuran 0 byte dan berumur lebih dari beberapa menit** — lock mati, aman dihapus.
- **Baru dibuat, atau berukuran lebih dari 0** — ada proses git yang sedang hidup.
  Tunggu. Menghapus lock milik proses hidup merusak index.

Lingkungan agent tidak punya izin hapus berkas secara bawaan; izinnya diminta ke pemilik
proyek, sekali per sesi.

Catatan: `.git/objects/maintenance.lock` berbeda — itu milik perawatan latar belakang git
dan tidak memblokir commit.

---

## Penomoran register saat sesi paralel

Bila lebih dari satu sesi menulis ke `docs/design/AUDIT_UIB.md`, nomor `U-NN` berurutan akan
bertabrakan: dua sesi sama-sama memakai nomor bebas berikutnya.

Selama aturan giliran (§1) dipatuhi, ini tidak terjadi — hanya satu sesi yang menulis pada
satu waktu. Bila kelak diputuskan menulis benar-benar paralel, blok nomor harus dibagi lebih
dulu dan dicatat di sini sebelum sesi mana pun mulai menulis.
