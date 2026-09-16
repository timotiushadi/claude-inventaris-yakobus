# Serah-Terima — Audit UI Blueprint, Sesi 6 dari 10

**Ditulis:** 16 September 2026 · **Sesi:** 6 (§5 Screen Inventory — Grup M dan N · 9 layar + lubang riwayat akun)
**Branch:** `audit/uib-sesi-06-grup-m-n`, dicabang dari `main` di `9743fc1`

Catatan ini untuk sesi 7. Bacanya setelah `CLAUDE.md`, `docs/INDEX.md`,
`docs/handoff/2026-09-10-checkpoint-2.6.md`, `docs/handoff/2026-09-10-audit-uib-sesi-1.md`,
`docs/handoff/2026-09-13-audit-uib-sesi-2.md`, `docs/handoff/2026-09-15-audit-uib-sesi-3.md`,
`docs/handoff/2026-09-15-audit-uib-sesi-4.md`, dan
`docs/handoff/2026-09-15-audit-uib-sesi-5.md` — bukan sebagai penggantinya.

Sesi ini **tidak menulis kode aplikasi** dan tidak menyentuh `app/`, `routes/`, `database/`,
`tests/`, `resources/js/pages/`, maupun `resources/js/components/`.

---

## 1. Yang selesai

| Berkas | Perubahan |
| --- | --- |
| `docs/design/AUDIT_UIB.md` | Lima belas temuan baru **U-70 s/d U-84**. Bukti tambahan pada U-08, U-13, U-25, U-42, U-54, U-65, dan U-69 tanpa nomor baru. Delapan keputusan pemilik proyek F-1 s/d F-8 dicatat. Tabel kemajuan §5 baris sesi 6 jadi Selesai; rekapitulasi dan riwayat diperbarui. 3.011 → **3.854 baris** |
| `docs/handoff/2026-09-15-audit-uib-sesi-5.md` | Utang sesi 5 dilunasi: varian keempat kegagalan git ditambahkan ke §7. 387 → 406 baris |
| `docs/handoff/2026-09-16-audit-uib-sesi-6.md` | Catatan ini |

Rekapitulasi register setelah sesi ini: **84 temuan** — 1 Blocking, 50 Major, 33 Minor.
82 `Terbuka`, 1 `Ditunda`, 1 `Ditutup`. Menurut Urgensi Fase: 22 `Sekarang`, 62 `Nanti`.

Tidak ada berkas lain yang disunting. Lima koreksi dokumen yang tampaknya perlu —
`docs/ROADMAP.md` (U-78), `docs/prd/10-multi-tenant-user-akses.md` (U-75, U-76),
`docs/prd/11-dashboard-laporan.md` (U-80), `docs/prd/07-mitra-po-pemeliharaan.md` (U-82), dan
`docs/architecture/overview.md` (U-83) — sengaja **tidak** dikerjakan: seluruhnya menyentuh
requirement atau rencana kerja, dan itu di luar batas audit (§0 Blueprint, ROADMAP §22).

---

## 2. Kesetiaan bahan — diuji sendiri, bukan diwarisi

Empat pemeriksaan dijalankan sebelum satu baris pun dibaca sebagai bukti:

1. **sha256 `.docx` Blueprint** cocok dengan yang tercatat di `AUDIT_UIB.md`:
   `0ca540d22724a8f86a76952d1264059c36167b727b46eb5c4aa29ff924b06331`.
2. **Ekstraksi ulang** dengan `uib_extract.py` menghasilkan berkas ber-md5
   `4ee03b6f16c0e76c3e41087a802f5eb4`, dan `diff` terhadap salinan provenance di repo
   menghasilkan **nol perbedaan**.
3. **Keadaan repositori** diperiksa sendiri: `main` di `9743fc1` (merge PR #24), working tree
   bersih selain dua berkas tak terlacak yang memang bukan milik repo
   (`.claude/settings.local.json`, `Claude outputs/`), tidak ada gembok git tertinggal.
4. **Angka baris `AUDIT_UIB.md`** dihitung sendiri dengan `wc -l`: 3.011, cocok dengan klaim
   handoff sesi 5. Berbeda dari sesi 5, klaim sesi sebelumnya kali ini terbukti benar.

`docs/requirement/extracted_requirement.txt` dipakai apa adanya. Nomor barisnya **tidak**
diwarisi — setiap pasal dicari ulang dengan `grep -n`. Lihat §7.

---

## 3. Keputusan pemilik proyek di sesi ini

Delapan pertanyaan diajukan sebelum satu berkas pun disentuh, dan seluruhnya dijawab
dengan pilihan A. Semua di bawah adalah jawaban pemilik proyek, bukan kesimpulan sesi ini.

1. **F-1 — Tiga sel kosong §9.2 dipecah dua, bukan satu atau tiga.** SCR-M02 dan SCR-N04
   menjadi U-70 (keduanya layar isian); SCR-M05 menjadi U-71 tersendiri. Alasannya: SCR-M05
   layar riwayat yang isinya tidak boleh diubah, bukan layar isian, dan pola ST-P4 justru
   memerintahkan hal yang berlawanan dengan S-04 untuknya. Digabung ke U-70, beratnya
   tenggelam. Setara preseden D-1 sesi 4 (U-38/U-39) dan E-1 sesi 5 (U-67/U-68).

2. **F-2 — Lubang riwayat akun dipecah dua.** U-72 untuk pertentangan nomor dan nama layar
   antara ADR-0003 dengan Blueprint; U-73 untuk ketiadaan SCR-M05 di daftar S-04 beserta dua
   jenis peristiwa yang tidak punya wujud. Alasannya: yang pertama pertentangan dengan
   dokumen beku dan butuh keputusan pemilik proyek; yang kedua lubang Blueprint biasa
   sejenis U-27. Obatnya berbeda, jadi satu baris status tidak dapat memikul keduanya.

3. **F-3 — U-74 bertingkat Major, bukan Blocking.** Alasannya mengikuti D-6 sesi 5: layar
   Grup M memang belum dibangun, jadi tidak ada pekerjaan yang berhenti. Blocking kedua yang
   tidak menghentikan apa pun akan melemahkan U-04 sebagai satu-satunya penanda mendesak.

4. **F-4 — Urgensi Fase dinilai per temuan, bukan disapu rata.** Dua temuan berurgensi
   `Sekarang` — U-78 dan U-84 — karena keduanya menyentuh penyusun menu di checkpoint 2.9
   yang ada di dalam fase berjalan. Tiga belas sisanya `Nanti`.

5. **F-5 — Angka keluaran FR-19 jadi nomor baru (U-79), bukan bukti pada U-66.** Alasannya:
   ringkasan U-66 khusus FR-18; satu baris status tidak dapat ditutup untuk dua angka yang
   berbeda pada dua pasal yang berbeda.

6. **F-6 — Grup M versus tabel bersama dipecah dua.** U-75 untuk tampilan lintas tenant,
   U-76 untuk kewenangan dan jejak penulisan. Alasannya: yang pertama butuh pengecualian
   tertulis pada K-01 seperti D-12; yang kedua butuh daftar kewenangan tulis per tabel yang
   tempatnya di luar Blueprint. Berbeda dari E-5 sesi 5, satu kalimat perbaikan tidak
   menutup keduanya.

7. **F-7 — Ketiadaan fase ROADMAP untuk Grup M dibuka sebagai nomor (U-78)**, bukan sekadar
   dilaporkan di catatan. Alasannya mengikuti D-3 sesi 4, dengan U-46 sebagai preseden
   langsung.

8. **F-8 — SCR-N01 dan N02 versus FR-19 dipecah dua.** U-80 untuk filter per tenant yang
   menyentuh K-01, U-81 untuk tombol Buat pada dokumen cetak beserta kekurangan filter
   SCR-N02. Alasannya: yang pertama butuh keputusan pemilik proyek, yang kedua cukup ditulis
   ulang sesi 8.

---

## 4. Lima belas temuan — ringkas

Rincian lengkap dengan kutipan dan sumber ada di `docs/design/AUDIT_UIB.md` §6.

| No | Tingkat | Urgensi | Inti |
| --- | --- | --- | --- |
| U-70 | Major | Nanti | SCR-M02 dan SCR-N04 tidak punya baris §9.2. Pada SCR-N04 yang hilang justru keadaan bawaannya: kolom penyedia yang memang dibiarkan kosong menurut NFR-10 |
| U-71 | Major | Nanti | SCR-M05 tidak punya baris §9.2, dan pola ST-P4 (tombol terkunci ditampilkan beserta alasannya) berlawanan dengan S-04 (layar hanya-tambah tanpa tombol sama sekali). Tidak ada baris yang memilih |
| U-72 | Major | Nanti | ADR-0003, skema database, migrasi, dan model sama-sama menyebut SCR-M04 "Log Perubahan Hak Akses" sebagai pemegang riwayat hak akses. Nama itu tidak ada di Blueprint; Blueprint menaruhnya di SCR-M05 yang tidak punya jalan masuk di §2, §3, maupun UF-14 |
| U-73 | Major | Nanti | S-04 tidak menyebut layar riwayat hak akses meski BR-181 mewajibkan pola hanya-tambah bagi tabel bersama. Dua dari empat jenis peristiwa — role diaktifkan kembali, role diganti — tidak punya wujud di §5 |
| U-74 | Major | Nanti | Galat "baris pengguna–tenant–role ganda" pada SCR-M03 membolehkan dua role dalam satu tenant, bertentangan dengan ADR-0002 dan batasan keunikan di basis data. Tidak ada layar untuk mengganti role |
| U-75 | Major | Nanti | SCR-M01, M03, dan M05 menampilkan gabungan lintas tenant tanpa pengecualian tertulis atas K-01, K-02, N-03, dan BR-167. Apakah Admin satu tenant dapat memberi role di tenant lain tidak dijawab dokumen mana pun |
| U-76 | Major | Nanti | BR-179 (kewenangan tulis per tabel bersama wajib tertulis), BR-180 (jejak tenant asal dan pelaku), dan BR-181 tidak punya wujud di Grup M. §10.1 hanya menelusurinya ke BR-08, BR-18, BR-167 |
| U-77 | Minor | Nanti | §10.1 menelusuri Grup M ke BR-08 yang mewajibkan dua lapis pembuangan, padahal FR-21 mencabut lapis keduanya bagi pengguna |
| U-78 | Major | **Sekarang** | Tidak ada fase ROADMAP yang membangun SCR-M01–M05. Setiap grup layar lain punya fasenya |
| U-79 | Minor | Nanti | SCR-N01 dan §10.2 menulis "13 keluaran"; FR-19 hanya punya dua belas. Sejenis U-66 |
| U-80 | Major | Nanti | FR-19 keluaran ke-12 menjanjikan filter per tenant; K-01, N-03, BR-167, dan kalimat SCR-N01 sendiri melarangnya |
| U-81 | Major | Nanti | Tombol Buat seragam SCR-N01 tidak cocok bagi lima dokumen cetak yang hanya terbit dari transaksinya sendiri (K-09, AC-02); lima filter SCR-N02 tidak memenuhi "filterable seluruh field" |
| U-82 | Major | Nanti | SCR-N03 mendaftar kelompok "usulan status vendor" yang tidak diwajibkan aturan mana pun, dan melewatkan pengingat aset terlewat jadwal FR-12 |
| U-83 | Major | Nanti | SCR-N04 bertujuan "Mengatur penerima" tetapi tidak memuat susunan penerima BR-158 dan DD-43. §7 memberinya kepada Admin tanpa baris di Section 8 |
| U-84 | Major | **Sekarang** | SCR-N04 tidak punya simpul di §3 maupun jalan masuk mana pun, sementara penyusun menu checkpoint 2.9 menyusun sidebar dari simpul §3 |

### Yang paling mendesak

**U-78 dan U-84 keduanya menyentuh checkpoint 2.9 Application Shell.** Penyusun menu di
checkpoint itu menyusun sidebar dari tiga belas simpul pohon navigasi. U-78: simpul 12
"Pengguna & Akses" menunjuk lima layar yang tidak punya fase sama sekali. U-84: SCR-N04
tidak punya simpul, jadi ia jatuh ke luar daftar dan tidak akan pernah dirender. Keduanya
perlu dijawab **sebelum** penyusun menu ditulis, bukan setelah Grup M dan N dibangun.

**U-04 tetap satu-satunya Blocking** dan tetap menghalangi checkpoint 2.6.

**U-72, U-74, U-75, dan U-76 berbentuk sama:** Blueprint dan repositori sama-sama hidup,
tetapi menggambarkan sistem yang berbeda. Repositori sudah membangun tabel, peristiwa, dan
batasan yang Blueprint tidak sebutkan; Blueprint menyebutkan layar yang repositori namai
lain. Grup M satu-satunya grup layar yang mekanismenya sudah dibangun lebih dulu daripada
layarnya, dan selisih itu baru terlihat sekarang.

---

## 5. Yang diperiksa, ternyata BUKAN temuan

Dicatat supaya sesi berikutnya tidak memeriksanya ulang.

| Yang diperiksa | Hasil |
| --- | --- |
| **Tabel `passkeys` dan kolom two-factor yang masih hidup di repo** | **Bukan pelanggaran ADR-0008.** `docs/ROADMAP.md` §25 menyatakan keduanya "dimatikan sebagai fitur yang **ditunda**, bukan dicabut". Migrasinya bahkan sudah disesuaikan ke konvensi ADR-0007 |
| **SCR-M01 s/d M04 vs FR-21 alur pembuatan dan pencabutan** | Cocok tahap demi tahap. Tiga tahap pembuatan (buat akun, beri role per tenant, pengguna masuk dan memilih tenant) tercermin di SCR-M02, M03, dan SCR-A02; dua tindakan pencabutan tercermin di SCR-M04 dengan bunyi konfirmasi yang sama persis |
| **Grup M vs ADR-0008** | Cocok. Tidak ada satu elemen pun di Grup M yang mengandaikan registrasi publik, verifikasi email, 2FA, maupun passkey. SCR-M02 hanya punya nama, email, dan saklar aktif |
| **Larangan hapus pengguna** | Dinyatakan **dua kali** dan konsisten: "tidak ada tombol Hapus" di elemen SCR-M01, dan "Disabled mutlak: tidak ada tombol Hapus Pengguna" di §9.2. Sesuai FR-21. Yang keliru hanya penelusurannya — itu U-77 |
| **"Tidak ada pewarisan akses antar tenant" pada SCR-M03 dan M04** | Cocok BR-167, dan dinyatakan di tiga tempat: elemen §5, peringatan tetap §9.2 SCR-M03, dan konfirmasi SCR-M04. Yang bermasalah bukan aturannya melainkan kalimat galat di sebelahnya (U-74) |
| **"Satu sesi satu tenant aktif" pada Grup M** | Tidak ada elemen Grup M yang melanggarnya dalam arti sesi. Yang melanggar dalam arti tampilan adalah isi tabelnya — itu U-75 |
| **SCR-N03 vs aturan yang menerbitkan notifikasi** | Dicari dengan `grep` di MRD dan seluruh PRD, bukan ditebak. Empat dari lima kelompok punya aturannya: Item Anak Tipe A (PRD-06), peminjaman lewat tenggat (BR-134, BR-158), draft menggantung (BR-123), penerapan ulang klasifikasi finansial (BR-172 butir e). Yang kelima tidak — itu U-82 |
| **SCR-N01 dan N02 vs K-09 dan AC-02** | Cocok pada prinsipnya: tidak ada layar tanda tangan di Grup N, hanya cetak dan unduh. Yang tidak cocok bentuk tombolnya — itu U-81 |
| **Pola U-45 di Grup M dan N** | **Tidak terulang.** SCR-N03 ditandai `Both` dan dicapai dari lonceng notifikasi di kedua shell. SCR-N02 Desktop-first dicapai dari SCR-N01 yang juga Desktop-first. Seluruh Grup M Desktop-first lewat rujukan "seluruh SCR-M" dan dicapai dari sidebar desktop. Tidak ada layar yang hanya dicapai dari layar Mobile-first tetapi ditandai Desktop-first |
| **Tiga sel kosong §9.2** | **Ketiganya nyata.** Diperiksa mesin: satu-satunya rujukan kolektif di §9.2 adalah `SCR-H01–H07`, dan itu tidak menutupi SCR-M02, SCR-M05, maupun SCR-N04 |
| **Sel kosong §7 di Grup M dan N** | Tidak ada. Ketujuh sel kosong §7 tetap seluruhnya Grup H, tertutup AC-01 sejak sesi 4 |
| **Baris rentang §7 `SCR-M01–M05`** | Bukan temuan tersendiri — kelima layarnya memang seragam kewenangannya, berbeda dari Grup H. Yang disembunyikan ditambahkan sebagai bukti pada U-54 |

---

## 6. Empat titipan sesi sebelumnya — jawabannya

Keempatnya diperiksa dari sisi Grup M dan N, dan **tidak ada yang membuka nomor baru**.

- **U-25 — dapatkah SCR-N03 memikul slot "Tugas Saya" di bar bawah ponsel.** Sanggup dari
  sisi perangkat: SCR-N03 satu-satunya layar Grup N yang ditandai `Both`. Tidak sanggup
  tanpa menciptakan penggandaan: header ponsel sudah memuat lonceng notifikasi yang menuju
  layar yang sama. Ditambah satu hal yang belum pernah dicatat — isi SCR-N03 tidak berbeda
  per role, sedangkan slot "Tugas Saya" menurut §4.2 justru berisi hal yang berbeda per role.
- **U-42 — apakah status Tertahan menerbitkan notifikasi.** **Tidak.** BR-175 mewajibkannya
  tampil di **dashboard** kedua tenant; kata notifikasi tidak muncul di BR-175, DD-50, maupun
  PRD-05. SCR-N03 memang tidak menyebutnya, dan itu **benar** terhadap requirement. Bentuk
  yang diputuskan D-5 tetap utuh. Satu akibat baru dicatat sebagai bukti: tanpa notifikasi
  yang menyeberang, tenant seberang hanya tahu bila seseorang kebetulan membuka dashboardnya
  — persis keadaan yang BR-175 hendak cegah. Itu pertanyaan requirement, tempatnya PRD-05.
- **U-65 — §10.1 baris SCR-N03/N04 tidak menyebut BR-172.** **Terbukti.** Barisnya berbunyi
  "FR-07 Notifikasi, FR-05 Draft, FR-10 Peminjaman, FR-21 — NFR-10". BR-172 tidak ada,
  padahal SCR-N03 sendiri mendaftar penerapan ulang klasifikasi finansial sebagai kelompok
  notifikasinya. Sisi SCR-K04 sudah tercatat sejak sesi 5; sisi Grup N kini lengkap.
- **U-13 — teks antarmuka berbahasa Indonesia di Grup M dan N.** Sembilan kalimat penegas
  dan enam label tombol dikumpulkan. Dua di antaranya menunjukkan mengapa teks perlu tinggal
  di satu tempat: kalimat lingkup laporan dan kalimat pewarisan akses masing-masing ditulis
  **dua kali dengan bunyi berbeda** — sekali di §5, sekali lagi di §9.2.

**U-05 — sisi Admin pada sesi audit tetap jatah sesi 7**, tidak disentuh di sini.

---

## 7. Hal teknis yang menghemat waktu sesi 7

- **Hitung sendiri jumlah baris tabel di `.docx`, jangan dari teks hasil ekstraksi.** U-79
  lahir begitu. Tabel FR-19 punya tiga belas baris, satu di antaranya baris judul kolom —
  jadi keluarannya dua belas. Skrip yang membaca `word/document.xml` dan mencetak tiap baris
  tabel beserta nomornya menyelesaikannya dalam satu jalan. Angka "13" di Blueprint dan
  angka "12" pada U-66 keduanya keliru dengan cara yang sama.

- **Repositori adalah alat uji, bukan sekadar tempat kerja.** Lima dari lima belas temuan
  sesi ini lahir dari membaca `database/migrations/`, `app/Models/`, dan `docs/adr/` —
  U-72, U-73, U-74, U-76, dan sebagian U-71. Grup M satu-satunya grup yang mekanismenya
  sudah hidup di repo sebelum layarnya dirancang, jadi selisih antara dokumen dan kode
  terlihat langsung. Perintah yang paling berguna: `grep -rn "user_tenant_role_events" docs/`,
  yang menunjukkan empat berkas menyebut SCR-M04 sementara Blueprint menyebut SCR-M05.

- **`docs/architecture/overview.md` § Data Ownership terpakai lagi**, seperti diramalkan
  handoff sesi 5. U-75, U-76, dan sebagian U-83 lahir dari sana. Yang belum pernah dicatat:
  `notification_settings` juga tabel bersama, dan `user_tenant_role_events` **tidak terdaftar
  di § Data Ownership sama sekali** walaupun tabelnya hidup sejak checkpoint 2.2.

- **Baca ROADMAP untuk mencari fase sebuah grup layar, bukan hanya untuk status checkpoint.**
  U-78 lahir dari memeriksa kedua belas fase satu per satu. Perintah yang cukup:
  `grep -n -i "pengguna\|SCR-M\|user & role" docs/ROADMAP.md` — hasilnya satu baris, dan
  baris itu ada di §25 Riwayat Blocker, bukan di fase mana pun.

- **Nomor baris MRD dicari ulang tiap sesi.** Yang diverifikasi benar di sesi ini pada
  `docs/requirement/extracted_requirement.txt`: BR-08 297 · BR-18 417 · BR-123 391 ·
  BR-134 475 · BR-158 529 · BR-167 838 · BR-172 725 · BR-175 850 · BR-179 841 · BR-180 844 ·
  BR-181 847 · DD-05 2573 · DD-43 2687 · DD-50 2708 · DD-52 2714 · FR-12 1719 · FR-15 1785 ·
  FR-18 2098 · FR-19 2110 · FR-21 2301 · NFR-10 2387 · Section 8 2783. Nomor yang dicatat
  adalah **baris labelnya**, teksnya ada di baris berikutnya. Periksa ulang sebelum dipakai.

- **Sunting `AUDIT_UIB.md` lewat skrip berjangkar.** Berkasnya kini **3.854 baris**. Skrip
  sesi ini memeriksa seluruh jangkarnya lebih dulu — lima jangkar teks ditambah tujuh titik
  sisip bukti yang dicari per blok — menolak menulis bila ada satu saja yang tidak cocok
  tepat satu kali, dan menolak jalan dua kali dengan memeriksa apakah `U-70` sudah ada.

- **Satu pemisah `---` mudah terlewat.** Skrip menyisipkan `---` antar blok baru tetapi lupa
  antara blok terakhir sesi lalu dengan blok pertama sesi ini. Ketahuan dari memeriksa
  sambungannya, bukan dari pemeriksa mekanis — tambahkan pemeriksaan itu bila menyunting lagi.

- **Periksa hasilnya mesin, jangan mata.** Pemeriksa sesi ini menghitung: blok §6 berurutan
  1..84 menaik · baris tabel status 1..84 menaik · setiap baris status sepuluh pipa ·
  Catatan Penutupan 84 · setiap blok baru memuat enam penanda wajib dan bertanda Sesi 6 ·
  **119 tabel Markdown seragam kolomnya** · rekapitulasi tertulis diadu sel demi sel dengan
  hitungan silang Tingkat × Status. Kutipan ber-`|` di-escape jadi `\|`.

- **Periksa baris yang TERHAPUS di `git diff`, bukan hanya yang ditambahkan.** Suntingan
  register sesi ini menghasilkan 848 sisipan dan **lima** baris terhapus; kelimanya jangkar
  rekapitulasi dan baris kemajuan yang memang diganti. Suntingan handoff sesi 5 menghasilkan
  19 sisipan dan **nol** hapus.

- **Rujukan silang yang ditulis dari ingatan prompt bisa menunjuk ke tempat yang tidak ada.**
  Draf pertama butir git di handoff sesi 5 menunjuk "varian ketiga di tabel bawah". Tabel
  empat varian itu ada di prompt sesi, **bukan di repo** — handoff sesi 2 menuliskannya
  sebagai prosa. Ketahuan lewat `grep`, lalu rujukannya dibetulkan.

- **Gembok git — pola sesi 5 tetap berlaku dan terpakai.** `mv`, bukan `rm`. `git commit`
  meninggalkan `HEAD.lock` tiap kali; warning `unable to unlink` pada `tmp_obj_*` dan
  `maintenance.lock` muncul tetapi tidak menyumbat apa pun.

- **Izin hapus berkas diminta di awal sesi dan diberikan.**

- **Jangan percaya klaim hijau dari catatan — termasuk catatan ini.** Kali ini seluruh klaim
  handoff sesi 5 yang diperiksa terbukti benar: angka 3.011 baris, sidik jari salinan
  provenance, dan keadaan `main`. Itu bukan alasan berhenti memeriksa.

---

## 8. Pertanyaan terbuka yang belum dijawab

Sesi berikutnya **tidak boleh** menjawabnya sendiri. Yang lama masih berlaku seluruhnya;
di bawah ini hanya yang lahir di sesi 6.

| No | Pertanyaan | Akibat bila belum dijawab |
| --- | --- | --- |
| U-78 | Fase mana yang membangun SCR-M01–M05, dan bagaimana penyusun menu memperlakukan simpul yang layarnya belum dibangun | **Menghalangi checkpoint 2.9.** Perbaikannya di `docs/ROADMAP.md`, bukan sesi 8 |
| U-84 | Di mana SCR-N04 tinggal, dan apakah simpul 13 dipecah jadi anak simpul | **Menghalangi checkpoint 2.9.** Sekaligus menjawab U-08 |
| U-72 | Layar mana pemegang riwayat hak akses, namanya apa, dari mana dicapai | Menghalangi fase yang membangun Grup M. Bila jawabannya mengubah ADR-0003, perubahannya lewat klarifikasi bertanggal, bukan penulisan ulang Blueprint |
| U-73 | Apakah layar riwayat hak akses masuk daftar S-04; apakah keempat jenis peristiwa ditampilkan apa adanya | Menghalangi fase yang membangun Grup M |
| U-74 | Rumusan galat satu-role-per-tenant; apakah penggantian role punya layar sendiri | Menghalangi fase yang membangun Grup M. Rumusan FR-21 tahap 2 ke PRD-10 lebih dulu |
| U-75 | Pengecualian K-01 untuk Grup M; apakah Admin satu tenant dapat memberi role di tenant lain | Menghalangi fase yang membangun Grup M. **Tempatnya PRD-10 lebih dulu** |
| U-76 | Daftar kewenangan menulis per tabel bersama sesuai BR-179 | Menghalangi fase yang membangun Grup M. Tempatnya PRD-10 atau `docs/architecture/overview.md` |
| U-80 | FR-19 keluaran ke-12 dipertahankan dengan pengecualian tertulis, atau filternya dicabut | Menghalangi Fase 10. **Tempatnya PRD-11 lebih dulu** |
| U-81 | Bentuk tombol kartu dokumen cetak pada SCR-N01; bagaimana "filterable seluruh field" diwujudkan | Menghalangi Fase 10. Cukup ditulis ulang sesi 8 |
| U-82 | Apakah kelompok "usulan status vendor" dicabut atau aturannya dinaikkan; apakah "pengingat terpisah" FR-12 berarti notifikasi | Menghalangi Fase 10. **Tempatnya PRD-07 lebih dulu** |
| U-83 | Apakah SCR-N04 memperoleh elemen susunan penerima BR-158; apakah pengaturannya per tenant | Menghalangi Fase 10. Jangkauan tenant menyentuh skema, tempatnya `docs/architecture/overview.md` |

Temuan `Nanti` lain — U-70, U-71, U-77, U-79 — tidak menunggu keputusan; seluruhnya
dikerjakan sesi 8.

Lima koreksi dokumen yang menunggu di luar Blueprint dan bukan jatah sesi 7:
`docs/ROADMAP.md` §5.2 (U-46) dan ketiadaan fase Grup M (U-78),
`docs/prd/07-mitra-po-pemeliharaan.md` (U-52, U-82),
`docs/prd/04-traceability-siklus-hidup.md` (U-60), `docs/prd/08-penyusutan.md` (U-61),
`docs/prd/10-multi-tenant-user-akses.md` (U-75, U-76), dan
`docs/prd/11-dashboard-laporan.md` (U-80).

---

## 9. Cakupan sesi 7

§6 sampai §10 sebagai satu kesatuan. Yang jatuh ke sana dari sesi ini dan sebelumnya:

- **U-05** — sisi Admin pada sesi audit. Tiga sisi lainnya sudah punya buktinya.
- **U-04** — sisi §6 UF-01, tempat kutipan "punya 1 tenant → langsung SCR-B01" berada.
  Satu-satunya Blocking, menghalangi checkpoint 2.6.
- **Seluruh lima belas temuan sesi ini berkolom Lintas-seksi `sesi 7`**, karena bagian
  seberangnya — §6 alur, §7 tabel akses, §9 state, §10 penelusuran — seluruhnya jatah sesi 7.
  Yang paling perlu diperiksa dari sisi seberang: U-72 (UF-14 melompati SCR-M05),
  U-77 dan U-76 (baris §10.1 Grup M), U-65 dan U-69 (baris §10.1 Grup N), U-79 (§10.2),
  U-83 (§10.3 dan baris §7 SCR-N04), serta U-84 (§3 simpul 13).
- **Jumlah layar 116**, bukan 114. Matriks cakupan masih menghitung 114 dan memang belum
  boleh dibangkitkan ulang — sesi 8 yang menyesuaikannya.

---

## 10. Keadaan repositori saat sesi ditutup

| Hal | Keadaan |
| --- | --- |
| Remote | `https://github.com/timotiushadi/claude-inventaris-yakobus.git` |
| Default branch | `main` di `9743fc1` saat sesi dimulai |
| Branch kerja | `audit/uib-sesi-06-grup-m-n` |
| Issue | `#25` |
| Commit | Tiga, dipisah per maksud: utang varian keempat gembok git pada handoff sesi 5 · register temuan · catatan serah-terima |

`git add` dijalankan dengan path eksplisit, tidak pernah `-A` — `docs/PARALLEL_SESSIONS.md`
§Aturan no. 4.

Lingkungan agent tidak punya kredensial GitHub. `git push` dari Windows; issue, PR, dan merge
lewat panel browser yang sudah login. Kata kunci penutup issue di GitHub hanya bahasa
Inggris — pakai `Closes #25`, bukan "Menutup #25".

---

## 11. Aturan kerja yang berlaku

Tidak berubah, dan terbukti berguna lagi:

- Kumpulkan pertanyaan terbuka **sebelum** mulai, sajikan untung-ruginya dalam tabel beserta
  saran, tunggu jawaban. Delapan pertanyaan sesi ini mengubah bentuk keluaran: tanpa F-1,
  F-2, F-6, dan F-8, delapan temuan akan menjadi empat baris status yang masing-masing
  memikul dua keputusan berbeda.
- **Jelaskan isi kode referensi dengan kalimat biasa di sebelahnya.** Pemilik proyek menegur
  sesi ini karena pesan pertamanya menyebut BR-, FR-, dan K- telanjang. Aturan ini ada di
  prompt sesi dan berlaku untuk seluruh keluaran, termasuk pesan percakapan — bukan hanya
  untuk isi register.
- Menemukan konflik antar dokumen: **STOP, laporkan, jangan mengarang aturan** (ROADMAP §22).
  U-72 contohnya — ADR berstatus Accepted menunjuk layar yang tidak ada di Blueprint, dan
  sesi ini berhenti di pelaporan.
- Dokumen sumber tidak menjawab sesuatu: **katakan, jangan diisi sendiri.** U-75 contohnya —
  apakah Admin satu tenant dapat memberi role di tenant lain tidak dijawab di mana pun.
- Blueprint tidak menambah, mengubah, atau menafsirkan ulang requirement. U-82 contohnya:
  SCR-N03 mendaftar kelompok notifikasi yang tidak diwajibkan aturan mana pun, dan itu
  dicatat sebagai temuan, bukan dibenarkan.
- Commit dipisah per maksud.
- ADR Accepted dan `FOUNDATION.md` tidak dibuka ulang.
- Temuan tidak pernah dihapus; yang berubah hanya statusnya, disertai tanggal dan alasan di
  kolom Catatan Penutupan.
- Satu sesi memegang giliran git pada satu waktu (`docs/PARALLEL_SESSIONS.md`).
