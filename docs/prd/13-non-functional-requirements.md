# 13 — Non-Functional Requirements

[← Index](README.md)

| No | Kebutuhan | Ketentuan |
|---|---|---|
| NFR-01 | Kualitas Data | Field berisiko variasi penulisan wajib memakai master/dropdown/autocomplete. Teks bebas hanya untuk field yang secara sifat unik per unit (mis. no. rangka/seri). *(v9.5)* Pengecualian Satuan Hitung dicabut bersama BR-07; kini dipilih dari daftar tertutup (BR-177) — **tidak ada lubang lagi** |
| NFR-02 | Validasi Input | Tahun Perolehan wajib date-picker/validasi rentang 1950–tahun berjalan |
| NFR-03 | Kompresi Gambar | Foto aset & foto pemeliharaan dikompresi otomatis: resolusi terbaca, ukuran kecil |
| NFR-04 | Kompatibilitas QR | QR aset wajib terbaca berbagai alat pemindai, tanpa bergantung koneksi internet |
| NFR-05 | Keamanan Akses Vendor | Akses dibatasi lingkup satu PO/sesi kerja. Token berakhir bersama sesi. Tanpa akun permanen |
| NFR-06 | Konkurensi | Penomoran aset aman dari race condition (penguncian baris pada tabel counter) |
| NFR-07 | Portabilitas Penyimpanan | Path file relatif melalui abstraksi filesystem, dapat pindah local disk → server/object storage tanpa ubah skema |
| NFR-08 | Skalabilitas Riwayat | Tabel riwayat status dipartisi per tahun; query lintas tahun tetap transparan |
| NFR-09 | Biaya Perangkat Lunak | OCR memakai library open-source & gratis, menghindari biaya berlangganan API komersial |
| NFR-10 | Kesiapan Integrasi Notifikasi | Modul notifikasi provider-agnostic. Kolom konfigurasi disediakan kosong; sistem tetap berjalan dengan Email |
| NFR-11 | Integritas Penutupan Periode | Sistem wajib mencegah penutupan Periode Stock Opname bila masih ada ruangan belum diaudit, atau masih ada temuan belum ditutup **dan** belum berstatus "Ditindaklanjuti — Proses Terpisah" |
| NFR-12 | Konsistensi Temuan | Sistem wajib mendeteksi & menggabungkan temuan bertentangan atas aset yang sama secara otomatis (BR-84) |
| NFR-13 | Ketertelusuran Penyusutan | Riwayat penyusutan tidak boleh ditimpa. Koreksi wajib menghasilkan baris penyesuaian baru sehingga jejak perhitungan lama tetap dapat diaudit |
| NFR-14 | Kesegaran Nilai Buku | Nilai buku tersimpan wajib dihitung ulang seketika saat nilai perolehan, masa manfaat, atau kelompok pajak diubah — tidak menunggu eksekusi tahunan |
| NFR-15 | Integritas Impor | Impor tidak boleh menjadi jalan pintas yang melewati validasi. Seluruh ketentuan input manual tetap berlaku kecuali kewajiban foto; baris gagal dilaporkan dan ditolak, tidak dipaksa masuk |
| NFR-16 | Ketepatan Pembagian Biaya | Pembagian biaya lain-lain wajib menghasilkan total yang sama persis dengan nilai pada invoice; sisa pembulatan dibebankan pada aset pertama |

Rujuk kembali NFR-11/12/13/14/15/16 ke modul terkait: [09-audit-stock-opname.md](09-audit-stock-opname.md), [08-penyusutan.md](08-penyusutan.md), [03-perolehan-aset.md](03-perolehan-aset.md).
