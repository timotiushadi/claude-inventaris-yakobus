# Handoff — Penutupan Fase 5 dan Kickoff Fase 6 (Maintenance, PO & Vendor)

**STATUS: FINAL (21 Oktober 2026) — Gate Fase 5 DITANDATANGANI pemilik 21 Oktober 2026 setelah uji asap peramban lulus; milestone M4 Asset Operations Ready tercapai** (sign-off di `docs/ROADMAP.md` §10). Dokumen ini tetap BUKAN rencana checkpoint Fase 6. **KODE FASE 6 TIDAK DIMULAI sebelum perencanaan Fase 6 dibahas bersama pemilik dan rencananya disetujui** (§5 dan §6).

Tanggal: 19 Oktober 2026 (disiapkan); difinalkan 21 Oktober 2026
Untuk: sesi Claude yang merencanakan (bersama pemilik) dan kemudian menjalankan Fase 6 (Gate Fase 5 sudah ditutup 21 Oktober 2026) (`docs/ROADMAP.md` §11: 6.1 sampai 6.12, PRD-07, dan grup layar UI Blueprint untuk Pemeliharaan/PO/Vendor yang dipilih saat perencanaan).
Ditulis oleh sesi yang menyiapkan checkpoint 5.9 (issue #190, branch `docs/190-gate-fase-5`, tingkat A: bukti dan sign-off).

## 1. Keadaan akhir Fase 5

- Checkpoint 5.0 sampai 5.8c `[x]` (9-15 Oktober 2026; §20C). 5.9 (Gate) `[x]` 21 Oktober 2026: Gate ditandatangani pemilik setelah uji asap peramban lulus (semua sesuai ekspektasi; satu temuan bukan-penghalang: roda mouse tidak menggulir dropdown Ruangan tujuan di dialog Pindahkan, issue #194, lunas 21 Oktober 2026 oleh PR #195, §4 butir 7). `main` di `3c078f4` (merge PR #189) saat Gate disiapkan.
- Empat butir Gate Fase 5 dikutip ke bukti di §10: tiga PASS; "cross-tenant operation tidak membypass tenant isolation" PASS DENGAN CATATAN (a) sampai (g). Catatan (d) (satu boolean Tertahan terlihat di sisi tujuan, G-169 butir 6) TIDAK dikonfirmasi eksplisit oleh pemilik, juga tidak saat tanda tangan; dibawa apa adanya sebagai catatan terbuka. Catatan lain diterima 19 Oktober 2026 (G-189).
- Seed: 3 tenant / 7 role / 57 permission / 180 `role_permissions` (tidak berubah sepanjang Fase 5). Patokan test saat Gate disiapkan (dijalankan sesi utama 15 Oktober 2026): SQLite 2019 test (2018 lulus, 1 dilewati), grup `mysql` 97/97, vitest 611 test (71 berkas), PHPStan 0 galat, CI tiga job hijau.
- Konflik OPEN: C19 (**arah pilihan A diputuskan 19 Oktober 2026**, tetap OPEN formal; tindak lanjut terjadwal sebelum Fase 7 dan migrasi data Fase 11), C21, C22, C23, C24, C25 (`docs/CONTEXT_VALIDATION_CONFLICTS.md`). Keputusan Gate lengkap: `docs/ROADMAP.md` §20C G-189.
- Yang SENGAJA belum ada: notifikasi telat pinjam (Fase 10); dashboard sungguhan untuk peminjaman, Tertahan, dan antrian TTD BA (pita Tertahan masih FIXTURE, hanya tautan hidup); pemeriksaan PO aktif (Fase 6) dan Periode Stock Opname berjalan (Fase 7) lewat kontrak G-71; SSR Inertia mati (`INERTIA_SSR_ENABLED=false`, G-188).

## 2. Uji asap peramban oleh pemilik (SEBELUM tanda tangan Gate)

**Hasil (21 Oktober 2026): pemilik menjalankan semua uji di bawah; hasilnya sesuai ekspektasi, dengan satu temuan bukan-penghalang (issue #194, lihat §1 dan ROADMAP §6 butir 6).** Daftar di bawah dipertahankan sebagai dokumentasi uji. Kondisi saat daftar disusun: layar Fase 5 tidak pernah dibuka di peramban oleh agen mana pun; yang terbukti hanya vitest dan test HTTP/Inertia. Uji berikut dilakukan pemilik di desktop DAN ponsel (lebar sempit), dengan akun ber-role sesuai (mis. Inventaris atau Admin SY; tenant kedua untuk uji dua sisi). Hasil dicatat di `docs/ROADMAP.md` §10, ganti baris "Uji asap peramban pemilik: MENUNGGU HASIL".

| # | Uji | Yang diperiksa |
| --- | --- | --- |
| 1 | Pindah tunggal dan koreksi | Dialog Pindahkan di Detail Aset dan kartu scan; aset berpindah, linimasa tab Riwayat Pemindahan terisi; koreksi dari Riwayat Pemindahan (SCR-F01) mengembalikan lokasi dan menambah baris pembatalan; koreksi ulang ditolak dengan pesan wajar |
| 2 | Pindah massal lewat keranjang | Tambahkan beberapa aset ke keranjang (kartu scan / Daftar Aset), buka SCR-F03, ruangan tujuan dan alasan per aset, hasil berhasil/dilewati/ditolak; keranjang kosong setelah Keluar dan ganti tenant |
| 3 | Pinjam, terlambat, kembali | Pinjamkan aset; muncul di Peminjaman Aktif (SCR-F05) dan panel Detail Aset; chip "Sedang Dipinjamkan"; peminjaman yang lewat tanggal tampil terlambat (chip varian dan filter Terlambat); Kembalikan dari kedua tempat; riwayat tetap ada |
| 4 | Buku Antar Tenant dua sisi | Pinjam ke Peminjam Internal (tenant lain); SCR-F11 di tenant asal (lengkap) dan di tenant tujuan (hanya cuplikan: tanpa tautan aset, tanpa ruangan asal); penanda Tertahan bila ada |
| 5 | Hibah dua sisi | Ajukan hibah (SCR-F08) dari Detail Aset; cetak BA (SCR-F12); unggah BA final; status Dihibahkan di asal; di tenant tujuan Terima (SCR-F13) membuka wizard berisi data hibah (blok baca-saja); finalisasi menerbitkan nomor baru bernilai opsi A; Buku Selesai di kedua sisi |
| 6 | QR ruangan sebelum login | Buka URL QR ruangan sebagai tamu, login, pilih tenant; kembali ke halaman ruangan (catatan: pengguna wajib ganti kata sandi sengaja ke Ubah Kata Sandi dulu, P2-a) |
| 7 | Panel "Pindahkan ke ruangan ini" | Di halaman ruangan (SCR-D02) dengan keranjang berisi aset: tombol membuka SCR-F03 dengan tujuan terisi; keranjang kosong = tombol nonaktif beralasan |
| 8 | Tampilan ponsel | Halaman ruangan (SCR-D02) dan Buku (SCR-F11): urutan, tombol tidak terpotong, target sentuh, tabel/kartu terbaca; ingat utang yang sudah dikenal: anak menu Pemindahan tidak terjangkau dari laci menu ponsel (hanya lewat tautan header; **LUNAS 19 Oktober 2026 oleh #192/#193**, drawer kini bercabang, ROADMAP §6 baris "Anak menu Pemindahan tidak terjangkau dari ponsel"), isian tanggal filter <44px |

Temuan yang bukan penghalang masuk `docs/ROADMAP.md` §6 "Utang dari Gate Fase 5" butir 6 (sudah: satu temuan, issue #194); temuan penghalang menunda tanda tangan dan perlu keputusan pemilik.

## 3. Konvensi yang diwarisi (ringkas; rujukan lengkap di `CLAUDE.md` §Konvensi Coding)

- **Penulis tunggal per kolom/tabel**: `AssetMover` (`assets.location_id`, `asset_transfers`, `moveMany`, `cancelTransfer`), `AssetLoanRecorder` dan `AssetLoanReturner` (`asset_loans`, `assets.is_on_loan`), `InterTenantTransferLedger` (Buku dan langkah), `InterTenantGrantor`/`InterTenantGrantReceiver` (proses hibah), `AssetStatusChanger` (status, sumber baru `InterTenantGrant`), `AssetNumberIssuer`. Kolom terjaga `Asset::GUARDED_COLUMNS` hanya berubah di `Asset::unlocking()`; penjaga ini TIDAK menutup pembaruan massal (utang butir 1 di §4).
- **Konkurensi**: urutan kunci baku (aset dulu; banyak aset terurut `id` huruf kecil `SORT_STRING`; pemindahan: aset -> status -> Ruangan -> Alasan; **Terima Hibah: Buku -> draft -> penghitung, menggantikan G-70 butir 1**), baca ulang di baris terkunci dan bandingkan nilai "yang dilihat pengguna" (`expected_*`), penjaga tepat-sekali di database (UNIQUE), pengecualian domain renderable dengan `report()` yang `Log::info` lalu `return true`, klaim "bersamaan" hanya sah di grup `mysql`. Penulis master yang bisa menunggu kunci batch memakai `ConcurrencyFailure::attempt()`.
- **Isolasi tenant**: objek tenant lain = 404; tabel dua sisi hanya lewat `TransferLedgerSideScope` dan payload daftar putih (`TransferLedgerRowPayload::forOrigin`/`forDestination`); tidak ada `runWithout` di jalur Buku.
- **Satu sumber aturan**: larangan pindah (`AssetMover::blockingReason()`), koreksi (`correctionBlockingReason()`), keterlambatan (`LoanTiming::evaluate()` dan `AssetLoanBuilder::overdue()`); jangan menulis aturan kedua, juga tidak di klien.
- **Teks dan warna**: grup `lang/id/ui.php`, empat ramp fondasi (netral, aksen, aksen 2, peringatan), `ZoomablePhoto`, `formatCalendarDate`/`todayInWib`.
- **Test**: SQLite untuk logika, grup `mysql` + `RequiresMySqlTestDatabase` (database `_test`) untuk kunci baris; bukti merah lewat mutasi sementara untuk klaim isolasi/penjaga.

## 4. Utang yang jatuh tempo di awal Fase 6 (rinci: ROADMAP §6 "Utang dari Gate Fase 5")

1. **Penjaga statis kapabilitas Policy — kerjakan DI AWAL Fase 6, SEBELUM Policy baru** (modul PO/pemeliharaan/vendor akan menambah banyak Policy): pindai literal kode kapabilitas (`'x.y'`) di `app/Policies` terhadap tabel `permissions`. F5-T8 hanya memindai `can:x.y` pada rute.
2. **Test penjaga G-71** `tests/Feature/Assets/AssetTransactionConditionsGuardTest.php` akan GAGAL begitu tabel `purchase_orders` lahir selagi `AssetTransactionConditions` masih terikat ke `PendingModuleTransactionConditions` (`AppServiceProvider`). Itu disengaja: Fase 6 WAJIB mengganti jawaban "modul belum ada" dengan pemeriksaan PO aktif sungguhan untuk pindah, pinjam, dan hibah (BR-137), bukan mematikan test. Periode Stock Opname (BR-142) tetap Fase 7.
3. **`EloquentAssetUsageProvider::sources()`**: master Jenis Pekerjaan (`master_work_types`) masih `[]` ("nol eksplisit"); daftarkan jalurnya saat tabel pemakainya lahir (G-49), dan penjaga G-64 akan memaksa pilihan itu untuk setiap kunci asing baru ke master. Mitra sudah terdaftar lewat `assets.mitra_id`; pemakaian Mitra oleh PO perlu ditambahkan saat tabel PO lahir.
4. **Celah pembaruan massal `assets`**: bila Fase 6 menyentuh `assets` lewat kueri massal, jangan melewati penjaga kolom terkunci; pertimbangkan builder penjaga seperti `AssetLoanBuilder`.
5. **PHPStan untuk `tests/`**: `phpstan.neon` hanya memindai `tests/Fixtures/`; berkas test Fase 5 tidak dianalisis (temuan lama: `match.unhandled` di `AssetMoverTest`, offset array di `AssetTransferConcurrencyTest`).
6. Utang dari Fase 4 yang tetap berlaku (G-66 celah cek-lalu-buang ke Fase 12, C24 penanda status komponen, C25 J06) dan C19 (tindak lanjut: catatan PRD-12/BR-159 dan perubahan `AssetMover`, sebelum Fase 7). Daftar default arsitek yang TETAP terbuka satu per satu: ROADMAP §6 butir 7 dan G-189 butir 5.
7. **Temuan uji asap Gate (issue #194)**: roda mouse tidak menggulir dropdown daftar Ruangan tujuan di dialog Pindahkan (dugaan: panel `SearchableSelect` di portal di luar dialog modal, terkunci gulir; belum dibuktikan di peramban). **LUNAS 21 Oktober 2026 oleh PR #195** (`Popover modal` pada `SearchableSelect`, merge 51e762d; pemilik mengonfirmasi scroll berjalan di peramban, sentuh di ponsel belum dikonfirmasi); bukan penghalang Gate (ROADMAP §6 butir 6).

## 5. Kesiapan Fase 6 (ROADMAP §11)

- Isi: 6.1 jadwal pemeliharaan, 6.2 rekomendasi (Upcoming/Due/Overdue), 6.3 pemeliharaan internal, 6.4 PO rutin, 6.5 PO insidental, 6.6 siklus hidup PO, 6.7 dokumen PO (cetak, tanda tangan fisik, unggah scan final; tanpa tanda tangan digital), 6.8 sesi vendor, 6.9 eksekusi pekerjaan vendor, 6.10 usulan status vendor, 6.11 antrian tindak lanjut, 6.12 status invoice/pembayaran. **Gate Fase 6 (enam butir)**: routine/incident maintenance lengkap; **vendor token isolation tervalidasi**; PO lifecycle lengkap; dokumen PO terlacak; work execution punya timestamp; hasil vendor masuk follow-up internal.
- Penomoran kerja Fase 6 ("Phase 6.x") belum ada: harus disusun bersama pemilik sebagai seksi baru sepola §20A/§20B/§20C (pola G-69: pemecahan checkpoint, keputusan wajib, default, usulan; risiko tinggi mendapat review independen dua kali). Sampai itu selesai, §11 memakai penomoran isi.
- **Batas isolasi baru: sesi dan token vendor.** Vendor bukan role dan tidak punya akun (BR-39/40, FR-14; AD-12, DD-11); aksesnya token per sesi kerja yang hanya dapat dibuka Inventaris (BR-153: tutup manual atau otomatis setelah 60 hari tanpa aktivitas). Ini batas isolasi yang BELUM punya padanan di ADR-0001 (tenant lewat `tenant_id` dan sesi pengguna): rancangan (penyimpanan dan hash token, kolasi `utf8mb4_bin` bila perlu, lingkup token hanya PO/sesi yang diotorisasi, tenant sumber, rate limit, pencabutan, apa yang dibaca vendor dan ditulis vendor) kemungkinan memerlukan ADR dan wajib dinilai `arsitek-opus`; jangan mengarang. Mitra dikelola Admin tenant SY saja (BR-152).
- Ketergantungan lain yang sudah tersedia dari Fase 5: kontrak `AssetTransactionConditions` (G-71), pola penulis tunggal + riwayat hanya-tambah, `UsageSource` dengan `whereNull`, pola Buku/dua sisi (bila PO kelak lintas tenant; belum dinyatakan di dokumen), `ConcurrencyFailure`.

## 6. Keputusan pemilik yang dibutuhkan di awal Fase 6 (jangan diisi sendiri)

- ~~Hasil uji asap (§2) dan konfirmasi catatan (d) saat tanda tangan Gate 5.9.~~ Uji asap lulus dan Gate ditandatangani 21 Oktober 2026; catatan (d) tidak dikonfirmasi eksplisit dan dibawa apa adanya sebagai catatan terbuka (pemilik masih dapat memutuskannya kapan saja).
- Pemecahan checkpoint Fase 6 dan urutan kerja; checkpoint berisiko tinggi (sesi/token vendor, PO lifecycle, penggantian jawaban PO aktif pada `AssetTransactionConditions`).
- Perlu ADR sesi/token vendor atau tidak (pemilik memutuskan; `arsitek-opus` menilai).
- Kapan menutup utang penjaga statis Policy (usulan: checkpoint pertama Fase 6) dan PHPStan untuk `tests/`.
- Tetap menunggu dari Fase 5 (tidak memblokir Fase 6): konfirmasi Bendahara opsi A/B nilai hibah, aset Hilang boleh dihibahkan, tenant tujuan nonaktif antara Diajukan dan BA final, S4/S8/S9, catatan pinjam ke Buku, aset baru di ruangan "Tidak Diketahui", U-98, dashboard data sungguhan.

## 7. Hal yang dokumen TIDAK jawab — jangan diisi sendiri

- Apakah PO bisa melibatkan lebih dari satu tenant (PRD-07 membatasi pengelolaan Mitra ke Admin tenant SY; lingkup tenant PO dan sesi vendor perlu dibaca dari PRD-07 dan diputuskan bila belum tegas).
- ~~Definisi tertulis "tingkat A/B/C" (pola kerja) tidak ditemukan.~~ **Dikoreksi 22 Oktober 2026:** definisinya ada di `CLAUDE.md` §Pembagian Subagent (A = menyentuh penulis data, urutan kunci, migrasi, isolasi tenant, atau auth produksi; B = kode produksi tanpa hal-hal itu, atau checkpoint test yang menjadi bukti Gate; C = dokumen atau teks saja). Catatan lama: di 5.9 tingkat A dipakai untuk bukti dan sign-off tanpa perubahan perilaku.
- ~~Tanggal tutup Gate dan bunyi final sign-off.~~ Ditentukan 21 Oktober 2026 (sign-off `docs/ROADMAP.md` §10).

## 8. Alur kerja (tidak berubah)

Rencana dan persetujuan dulu (`arsitek-opus` menyusun rencana checkpoint dan review sebelum merge), lalu issue GitHub, branch, review, lalu commit/push/merge oleh pemilik. Rantai pemeriksaan: `vendor/bin/pint` · `vendor/bin/phpstan analyse` · `php artisan test` · `php artisan migrate:fresh --seed` (bukan pada database `inventory_yakobus` di sesi agent) · `npm run check` · `npm run build`; test MySQL: `DB_CONNECTION=mysql DB_DATABASE=inventory_yakobus_test php artisan test --compact --group=mysql`. Aturan sesi paralel: `docs/PARALLEL_SESSIONS.md`.
