# 04 — Traceability & Siklus Hidup Aset

[← Index](README.md) · Terkait: [05-pemindahan-aset.md](05-pemindahan-aset.md), [08-penyusutan.md](08-penyusutan.md)

## Traceability — Aturan Inti Sistem

Ini adalah fondasi seluruh modul transaksional: **tabel master menyimpan kondisi terkini saja, seluruh perubahan lewat riwayat append-only.**

- **BR-18** — Tabel master aset hanya menyimpan kondisi **terkini** (lokasi, status, nilai buku saat ini).
- **BR-19** — Kolom lokasi, status, dan nilai buku **hanya** boleh berubah melalui proses transaksi resmi. Tidak ada edit manual langsung di luar proses tersebut.
- **BR-20** — Seluruh tabel riwayat bersifat **append-only**. Data lama tidak pernah ditimpa maupun dihapus.
- **BR-21** — Setiap perubahan status aset wajib tercatat di riwayat beserta transaksi pemicunya.
- **BR-22** — Setiap perubahan karakteristik ruangan dicatat **lengkap** (sebelum → sesudah), termasuk perubahan penamaan.

> Aturan ini berlaku sebagai prinsip lintas modul — dirujuk oleh pemindahan (BR-83, BR-143), penyusutan (BR-102, NFR-13), audit, dan sekarang juga tabel data induk Central DB (BR-181).

## FR-09 — Siklus Hidup Aset

| Proses                      | Alur                                                                                                          |
| --------------------------- | ------------------------------------------------------------------------------------------------------------- |
| Pemindahan                  | Lihat [05-pemindahan-aset.md](05-pemindahan-aset.md)                                                          |
| Penggantian                 | Aset lama → status "Nonaktif (Diganti)". Aset baru mendapat nomor baru, keduanya tertaut                      |
| Penghapusan                 | Catat → status "Dalam Proses Penghapusan" → BA draft → cetak → TTD 4 pihak → scan → unggah → status "Dihapus" |
| Hibah                       | Alur sama dengan penghapusan, status akhir "Dihibahkan"                                                       |
| Pelepasan Komponen (Tipe B) | Status komponen → "Dihapus", jumlah set berkurang, riwayat tercatat, **tanpa BA**                             |

## Business Rules — Siklus Hidup Aset (§3.5)

- **BR-23** — Pemindahan, pemeliharaan, dan penghapusan dicatat **langsung** oleh petugas berwenang, tanpa approval berjenjang di sistem.
- **BR-24** — Saat penghapusan dicatat, status aset otomatis "Dalam Proses Penghapusan" dan dikecualikan dari audit.
- **BR-25** — BA Penghapusan terbit otomatis berstatus **DRAFT** tanpa tanda tangan. Final hanya setelah scan ber-tanda tangan diunggah.
- **BR-26** — BA Penghapusan wajib ditandatangani **4 pihak**: Pelaksana, Inventaris, Sie Sarpras, Romo Kepala Paroki.
- **BR-27** — Romo Kepala Paroki = penandatangan wajib BA di **seluruh tenant** (Stasi & Kapel diketuai Romo Paroki).
- **BR-28** — Aset keluar karena hibah memakai status "Dihibahkan", tetap melalui proses BA yang sama.
- **BR-29** — Pada penggantian aset, aset lama berstatus "Nonaktif (Diganti)" dan tertaut ke aset baru untuk histori.

Dokumen terkait: BA Penghapusan, BA Hibah Antar Tenant, BA Rekap Audit — daftar lengkap penandatangan tiap dokumen ada di [11-dashboard-laporan.md](11-dashboard-laporan.md) (FR-19).
