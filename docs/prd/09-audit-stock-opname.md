# 09 — Audit & Stock Opname

[← Index](README.md) · Terkait: [02-master-status-aset.md](02-master-status-aset.md) (`wajib_diaudit`), [05-pemindahan-aset.md](05-pemindahan-aset.md) (kecuali PO aktif/dipinjamkan)

## FR-16 — Audit & Stock Opname

### Struktur Tiga Tingkat

| Tingkat              | Isi                                                                                                            |
| -------------------- | -------------------------------------------------------------------------------------------------------------- |
| Periode Stock Opname | Entitas induk (mis. "Stock Opname 2026"). Dibuka Admin/Inventaris. Daftar ruangan wajib diaudit dipilih manual |
| Sesi Audit Ruangan   | 1 sesi = 1 ruangan. Ditutup manual auditor. Boleh digantung & dilanjut hari lain oleh petugas berbeda          |
| Hasil Scan Aset      | Catatan per aset dalam satu sesi                                                                               |

### Alur Proses

| Tahap                   | Kegiatan                                                                                                                                 |
| ----------------------- | ---------------------------------------------------------------------------------------------------------------------------------------- |
| 1. Buka periode         | Admin/Inventaris buka Periode, pilih ruangan wajib audit (ruangan tertentu boleh dikecualikan)                                           |
| 2. Mulai sesi ruangan   | Auditor buka halaman audit pilih ruangan, ATAU scan QR ruangan lalu "Mulai Audit". Sesi lama tergantung → konfirmasi, lanjutkan sesi tsb |
| 3. Scan aset            | Auditor scan QR aset satu per satu                                                                                                       |
| 4. Verifikasi komponen  | Item Anak Tipe B dihitung manual di layar                                                                                                |
| 5. Verifikasi kewajiban | Item Anak Tipe A: cek dokumen fisik ada/tidak, tenggat lewat/tidak                                                                       |
| 6. Verifikasi ruangan   | Karakteristik ruangan diverifikasi — auditor **hanya** catat temuan, tidak ubah data                                                     |
| 7. Tandai tak ditemukan | Auditor tandai **manual** — tidak ada penandaan otomatis                                                                                 |
| 8. Tutup sesi           | Manual oleh auditor                                                                                                                      |
| 9. Tindak temuan        | Inventaris tindak seluruh temuan, tutup manual dengan catatan                                                                            |
| 10. Tutup periode       | Setelah seluruh ruangan selesai **dan** seluruh temuan tertutup **atau** "Ditindaklanjuti — Proses Terpisah"                             |
| 11. BA Rekap            | Satu BA untuk seluruh periode → cetak → TTD Auditor, Inventaris, Romo → scan → unggah                                                    |

### Penanganan 6 Skenario

| Skenario                                              | Tindakan Sistem                                                                               |
| ----------------------------------------------------- | --------------------------------------------------------------------------------------------- |
| Aset ditemukan sesuai catatan                         | Cocok, tidak jadi temuan                                                                      |
| Ditemukan di ruangan berbeda                          | Konfirmasi auditor. Lokasi **tetap** di ruangan lama sampai ada pemindahan resmi. Jadi temuan |
| Tidak ditemukan                                       | Ditandai manual → temuan                                                                      |
| Dua temuan bertentangan (hilang di A, ditemukan di B) | Sistem **otomatis menggabungkan** jadi satu temuan (BR-84, NFR-12)                            |
| Kondisi beda dari catatan                             | Masuk temuan + catatan **dulu**, baru status aset diperbarui                                  |
| Barang fisik ada, tak terdaftar                       | Dicatat sebagai temuan. **Tidak** langsung didaftarkan sebagai aset                           |

### Pengecualian dari Kewajiban Scan

- Aset berstatus keluar: Dalam Proses Penghapusan, Dihapus, Dihibahkan, Nonaktif (Diganti) — via penanda `wajib_diaudit` (lihat [02-master-status-aset.md](02-master-status-aset.md)).
- Aset dalam Purchase Order aktif — dikecualikan, tapi info keberadaan tetap tampil ke auditor agar tidak disangka hilang.

### Daftar Temuan Audit

| Aspek                             | Ketentuan                                                                                                                                          |
| --------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------- |
| Sumber                            | Hasil sesi audit: aset hilang, salah ruangan, kondisi beda, selisih komponen, kewajiban menyimpang, karakteristik tak sesuai, barang tak terdaftar |
| Penindak                          | Inventaris                                                                                                                                         |
| Penutupan                         | Manual, wajib disertai catatan. **Tidak hilang otomatis** walau aset terkait sudah diproses                                                        |
| Pembeda dari Daftar Tindak Lanjut | Daftar Tindak Lanjut bersumber usulan vendor saat pemeliharaan; Daftar Temuan Audit bersumber stock opname                                         |

### Audit Lintas Tenant

Auditor Paroki boleh mengaudit ruangan Stasi/Kapel (**bila** punya baris role Auditor di tenant tsb — BR-81, BR-167). Pada BA Rekap tenant Stasi/Kapel, penandatangan Inventaris = Inventaris tenant tsb; Romo Paroki tetap jadi penandatangan.

## Business Rules — Audit & Stock Opname (§3.11)

- ~~**BR-55**~~ — DICABUT. Digantikan **BR-79** (sesi boleh dilanjutkan petugas berbeda).
- **BR-56** — Aset tak ditemukan/beda kondisi → **Temuan**, tidak langsung memicu penghapusan otomatis.
- **BR-57** _(direvisi v9.3)_ — Pengecualian audit berdasar penanda `wajib_diaudit` pada status yang disandang (BR-165), **bukan** daftar nama status. Nilai seed hasilkan 4 status keluar dikecualikan. Status tambahan Admin ikut berperilaku benar tanpa perubahan kode.
- **BR-58** — Scan QR ruangan **tidak** otomatis mulai sesi audit. Wajib tekan "Mulai Audit" secara sengaja.
- **BR-76** — Audit dinaungi entitas **Periode Stock Opname**. Dibuka Admin/Inventaris, daftar ruangan wajib diaudit dipilih **manual**. Ruangan boleh dikecualikan.
- **BR-77** — Satu sesi audit mencakup **satu ruangan**.
- **BR-78** — Sesi audit ditutup **manual** oleh auditor, tidak otomatis. Boleh digantung & dilanjutkan hari lain.
- **BR-79** — Sesi tergantung boleh dilanjutkan petugas **berbeda** (menggantikan BR-55).
- **BR-80** — Audit ulang ruangan sedangkan sesi lama belum ditutup → minta konfirmasi; bila masih dapat dilanjutkan, sesi itu yang diteruskan.
- **BR-81** _(diperjelas v9.3)_ — Auditor Paroki boleh audit ruangan Stasi/Kapel **selama** punya baris role Auditor di tenant tsb (BR-167) — tidak ada hak audit otomatis dari tenant induk.
- **BR-82** — Aset tak discan hingga sesi tutup **tidak otomatis** dianggap hilang. Auditor wajib **menandai manual**.
- **BR-83** — Aset ditemukan di ruangan berbeda **tidak otomatis** berpindah lokasi. Tetap di ruangan lama sampai ada transaksi pemindahan resmi (konsisten BR-19).
- **BR-84** — Dua temuan bertentangan atas 1 aset → sistem **otomatis menggabungkan** jadi satu temuan.
- **BR-85/86** — Kondisi beda dari catatan → temuan+catatan **dulu**, baru status diperbarui. Barang tak terdaftar → temuan, **tidak** langsung jadi aset.
- **BR-87** — Aset dalam PO aktif → dikecualikan scan, tapi keberadaannya tetap ditampilkan ke auditor.
- **BR-88** — Item Anak Tipe B: dihitung manual di layar. Selisih jumlah = temuan.
- **BR-89** — Item Anak Tipe A: cek keberadaan dokumen fisik & status tenggat (lewat/tidak). Penyimpangan salah satunya = temuan.
- **BR-90** — Karakteristik Ruangan diverifikasi; auditor **hanya** catat temuan, **tidak** boleh ubah data.
- **BR-91** — Temuan ditindak & ditutup oleh **Inventaris**, manual disertai catatan. Tidak hilang otomatis walau aset terkait sudah diproses.
- **BR-92** _(direvisi v9.1)_ — Periode ditutup hanya bila **seluruh** ruangan selesai diaudit **dan** seluruh temuan tertutup **atau** berstatus "Ditindaklanjuti — Proses Terpisah" (BR-160).
- **BR-93/94** — BA Rekap terbit setelah periode ditutup — **satu** dokumen untuk seluruh periode (bukan per ruangan). **3 penandatangan**: Auditor, Inventaris, Romo Kepala Paroki. Untuk tenant Stasi/Kapel: Inventaris = Inventaris tenant tsb, Romo Paroki tetap.
- **BR-160** _(baru v9.1)_ — Temuan berproses administratif panjang (mis. BA Penghapusan) dapat diberi status "Ditindaklanjuti — Proses Terpisah" oleh Inventaris + link ke transaksi terkait. Memenuhi syarat penutupan periode, namun tetap termonitor sampai proses aslinya tuntas.
