# Serah-Terima — Audit UI Blueprint, Sesi 4 dari 10

**Ditulis:** 15 September 2026 · **Sesi:** 4 (§5 Screen Inventory — Grup E, F, G, H · 38 layar)
**Branch:** `audit/uib-sesi-04-grup-e-h`, dicabang dari `main` di `0e36425`

Catatan ini untuk sesi 5. Bacanya setelah `CLAUDE.md`, `docs/INDEX.md`,
`docs/handoff/2026-09-10-checkpoint-2.6.md`, `docs/handoff/2026-09-10-audit-uib-sesi-1.md`,
`docs/handoff/2026-09-13-audit-uib-sesi-2.md`, dan
`docs/handoff/2026-09-15-audit-uib-sesi-3.md` — bukan sebagai penggantinya.

Sesi ini **tidak menulis kode aplikasi** dan tidak menyentuh `app/`, `routes/`, `database/`,
`tests/`, `resources/js/pages/`, maupun `resources/js/components/`.

---

## 1. Yang selesai

| Berkas | Perubahan |
| --- | --- |
| `docs/design/AUDIT_UIB.md` | Dua puluh satu temuan baru **U-35 s/d U-55**. Bukti tambahan pada U-05, U-13, dan U-26 tanpa nomor baru. Tabel kemajuan §5 baris sesi 4 jadi Selesai; rekapitulasi dan riwayat diperbarui. 1.370 → 2.199 baris |
| `docs/handoff/2026-09-15-audit-uib-sesi-4.md` | Catatan ini |

> **Koreksi 15 September 2026 (sesi 5).** Angka "2.199 baris" pada baris tabel di atas
> **salah**. Yang benar **2.211 baris** — dihitung dengan `wc -l` pada berkas yang sama.
> Angka itu diambil sebelum keputusan U-42 (D-5) disisipkan ke blok U-42 dan tidak dihitung
> ulang sesudahnya, jadi melesetnya dua belas baris. Angka yang sama muncul lagi di §6 dan
> dikoreksi di sana juga. Teks aslinya dipertahankan sebagai jejak.

Rekapitulasi register setelah sesi ini: **55 temuan** — 1 Blocking, 27 Major, 27 Minor.
54 `Terbuka`, 1 `Ditutup`. Menurut Urgensi Fase: 19 `Sekarang`, 36 `Nanti`.

Tidak ada berkas lain yang disunting. Dua koreksi yang tampaknya perlu — `docs/ROADMAP.md`
§5.2 (U-46) dan `docs/prd/07-mitra-po-pemeliharaan.md` (U-52) — sengaja **tidak** dikerjakan:
keduanya menyentuh requirement, dan itu di luar batas audit (§0 Blueprint, ROADMAP §22).

---

## 2. Kesetiaan bahan — diuji sendiri, bukan diwarisi

Tiga pemeriksaan dijalankan sebelum satu baris pun dibaca sebagai bukti:

1. **sha256 `.docx` Blueprint** cocok dengan yang tercatat di `AUDIT_UIB.md`:
   `0ca540d22724a8f86a76952d1264059c36167b727b46eb5c4aa29ff924b06331`.
2. **Ekstraksi ulang** dengan `uib_extract.py` menghasilkan berkas ber-md5
   `4ee03b6f16c0e76c3e41087a802f5eb4`, dan `diff` terhadap salinan provenance di repo
   menghasilkan nol perbedaan.
3. **Keadaan repositori** diperiksa sendiri: `main` di `0e36425`, working tree bersih selain
   dua berkas tak terlacak yang memang bukan milik repo (`.claude/settings.local.json`,
   `Claude outputs/`), tidak ada gembok git tertinggal.

`docs/requirement/extracted_requirement.txt` dipakai apa adanya. Nomor barisnya **tidak**
diwarisi dari catatan mana pun — setiap pasal dicari ulang dengan `grep -n`.

---

## 3. Keputusan pemilik proyek di sesi ini

Empat pertanyaan diajukan sebelum satu berkas pun disentuh. Semua jawaban di bawah adalah
jawaban pemilik proyek, bukan kesimpulan sesi ini.

1. **D-1 — Sebelas sel kosong §9.2 dipecah dua, bukan satu atau sebelas.** Sembilan layar
   biasa menjadi U-38; SCR-E06 dan SCR-F01 menjadi U-39 tersendiri. Alasannya: keduanya
   layar append-only S-04, dan dua layar S-04 lainnya (SCR-C14, SCR-K02) punya baris §9.2
   berisi "Disabled mutlak". Digabung ke U-38, beratnya tenggelam.

2. **D-2 — Rumusan §5 yang longgar pada SCR-E06 dan SCR-F01 jadi bukti pada U-30**, bukan
   nomor baru. Alasannya: satu keputusan — "§5 keempat layar S-04 disamakan bunyinya dengan
   S-04" — menutup SCR-C14, SCR-E06, dan SCR-F01 sekaligus. Membuka nomor baru berarti
   menulis temuan yang sama dengan kata lain.

3. **D-3 — Pertentangan yang bukan salah Blueprint tetap masuk `AUDIT_UIB.md`**, bukan
   `docs/CONTEXT_VALIDATION_CONFLICTS.md`. Dua temuan kena aturan ini: U-46 (ROADMAP §5.2 vs
   BR-136) dan U-52 (MRD FR-15 vs dirinya sendiri). Alasannya: satu register untuk sepuluh
   sesi; C1–C13 seluruhnya sudah Closed, dan membukanya lagi berarti dua register hidup
   bersamaan. Keduanya diberi kalimat yang menyatakan sisi Blueprint-nya bersih.

4. **D-4 — U-42 berurgensi `Sekarang`**, satu-satunya di antara 21 temuan sesi ini.
   Alasannya: blok dashboard untuk status Tertahan adalah milik checkpoint 2.10 dan 2.11
   yang ada di dalam fase berjalan, dan `DASHBOARD_BLOCK_MAPPING.md` sudah Ratified —
   keputusan yang turun belakangan berarti menyisipkan blok ke pemetaan yang sudah beku.
   Pemindahan antar tenant sendiri baru Fase 5, jadi pilihan `Nanti` juga dapat dibela.

5. **D-5 — bentuk U-42 diputuskan di sesi yang sama.** (a) Buku Perpindahan Antar Tenant
   memperoleh ID layar sendiri di Grup F, bukan tab SCR-F01 — karena S-04 melarang tombol
   ubah dan hapus pada SCR-F01, sedangkan baris Tertahan justru wajib dapat ditindak.
   (b) Status Tertahan menjadi blok SCR-B01 tersendiri, bukan menumpang blok peminjaman —
   karena blok itu hanya mengenal peminjaman dan hibah yang macet tidak punya tempat di sana.

   **Keputusan ini menambah satu layar: 114 menjadi 115.** Sesi 8 wajib menyesuaikan §5, §7,
   §8, §9.2, §10.1, `UIB_COVERAGE.md`, dan aritmetika pembagian sesi di `AUDIT_UIB.md` §5.

   **U-42 tetap `Terbuka`.** Yang diputuskan bentuknya, bukan seluruh temuannya. Dua hal masih
   menggantung: kalimat yang mendamaikan K-01/K-02 dengan BR-175 belum ada di dokumen mana pun
   dan wajib naik ke `docs/prd/05-pemindahan-aset.md` lebih dulu, dan U-23 tetap prasyarat
   karena `DASHBOARD_BLOCK_MAPPING.md` berstatus Ratified tanpa kelas dalam urutan sumber
   kebenaran.

---

## 4. Dua puluh satu temuan — ringkas

Rincian lengkap dengan kutipan dan sumber ada di `docs/design/AUDIT_UIB.md` §6.

| No | Tingkat | Urgensi | Inti |
| --- | --- | --- | --- |
| U-35 | Major | Nanti | SCR-E01 memuat kolom "tenant pemilik"; deret kode Lokasi Utama global lintas tenant, dan Blueprint tidak menyatakan daftarnya disaring ke tenant aktif |
| U-36 | Major | Nanti | SCR-E04 tidak punya field kode dua digit sub-lokasi, padahal FR-04 memakainya pada Nomor Ruangan dan BR-162 menuntut penomoran berjarak |
| U-37 | Minor | Nanti | SCR-E03 dan SCR-D02 menampilkan ruangan beserta asetnya dengan susunan aksi berbeda, tanpa pembagian peran tertulis |
| U-38 | Major | Nanti | Sembilan layar tanpa baris §9.2: E01, E05, E07, F06, F10, G02, G05, G07, G13 |
| U-39 | Major | Nanti | SCR-E06 dan SCR-F01 layar append-only tanpa baris §9.2 sama sekali |
| U-40 | Major | Nanti | §7 memberi Sarpras dan Romo `—` pada SCR-F08, padahal keduanya penandatangan BA Hibah; AC-03 tidak menyebut F08 |
| U-41 | Minor | Nanti | SCR-F08 tidak menyebut kolom tanda tangan BA Hibah (BR-154) |
| U-42 | Major | **Sekarang** | Buku Perpindahan Antar Tenant dan status Tertahan (BR-175, DD-50) tidak punya layar maupun blok dashboard. Bentuknya diputuskan di sesi ini — lihat D-5 |
| U-43 | Major | Nanti | SCR-F07 memisahkan "tenant tujuan" dari Peminjam, bertentangan dengan BR-155; siklus pinjamnya tidak punya penutup |
| U-44 | Major | Nanti | Pengecualian mutlak BR-165 tidak muncul di Grup F maupun pola ST-P4 |
| U-45 | Major | Nanti | SCR-F10 Desktop-first padahal hanya dicapai dari SCR-F02 dan SCR-F03 yang Mobile-first |
| U-46 | Minor | Nanti | ROADMAP §5.2 menulis Pemindahan Massal "same destination" |
| U-47 | Major | Nanti | Tiga dari enam status PO tidak punya layar yang menyatakan perpindahannya |
| U-48 | Major | Nanti | BR-47 menyatakan penyelesaian sebagian sah, tetapi §9.2 SCR-G14 menulisnya sebagai Error |
| U-49 | Minor | Nanti | Crosscheck SCR-G14 hanya membandingkan jumlah; BR-46 menuntut tiga pemeriksaan |
| U-50 | Major | Nanti | Penutupan otomatis sesi kerja setelah 30 hari (BR-153) tidak punya wujud |
| U-51 | Minor | Nanti | SCR-G04 dan SCR-G05 tidak punya tempat untuk catatan komponen Item Anak Tipe B (BR-70) |
| U-52 | Major | Nanti | MRD FR-15 bertentangan dengan dirinya sendiri soal usulan ditolak |
| U-53 | Minor | Nanti | Status pembayaran PO tidak pernah dienumerasi di dokumen mana pun |
| U-54 | Major | Nanti | Satu baris kolektif ST-P7 untuk tujuh layar Grup H yang tidak sejenis |
| U-55 | Minor | Nanti | SCR-H03 tidak menyatakan perilaku bila yang terbaca bukan QR aset |

### Yang paling mendesak

**U-42 satu-satunya `Sekarang`.** Ia menyentuh checkpoint 2.10 dan 2.11. Bentuknya sudah
diputuskan di sesi ini (D-5) — layar sendiri di Grup F, blok SCR-B01 sendiri — tetapi
jalannya masih terhalang U-23: selama urutan sumber kebenaran untuk
`DASHBOARD_BLOCK_MAPPING.md` belum ditetapkan, tidak ada dasar menambahkan blok ke pemetaan
yang sudah Ratified.

**U-40, U-44, U-47, dan U-50 mengenai Fase 5 dan Fase 6.** Keempatnya berbentuk sama:
aturan MRD yang tidak punya wujud di layar mana pun, bukan layar yang salah menuliskannya.

**U-04 tetap satu-satunya Blocking** dan tetap menghalangi checkpoint 2.6.

---

## 5. Yang diperiksa, ternyata BUKAN temuan

Dicatat supaya sesi berikutnya tidak memeriksanya ulang.

| Yang diperiksa | Hasil |
| --- | --- |
| **Tujuh sel kosong §7, seluruhnya Grup H** | **Tertutup AC-01**: "Grup H tidak muncul pada tabel ini karena Vendor bukan role sistem dan tidak memiliki akun", dasarnya FR-21 Batasan. Bukan lubang. Dicatat sejak sesi 1 sebagai calon temuan; verifikasinya selesai di sini |
| **Grup H vs RP-01 mobile-first** | Cocok. §8 mendaftar SCR-H01 s/d SCR-H07 satu per satu di baris Mobile-first — tidak lewat rujukan kolektif — jadi RP-01 "tanpa kecuali" benar-benar tercermin |
| **Grup H vs FR-21 Batasan** | Cocok. Ditelusuri elemen demi elemen pada ketujuh layar: tidak ada satu pun yang menyentuh pengelolaan pengguna, role, atau akun |
| **SCR-H05 vs BR-71** | Cocok, kata demi kata: "Item Anak tidak dapat diusulkan — bagian ini tidak dirender" |
| **SCR-E07 vs K-05 dan FR-06** | Cocok. Elemennya menyatakan sendiri "QR ruangan berisi tautan halaman, tidak dicetak sebagai stiker", dan hanya menyediakan tombol Unduh |
| **SCR-E07 ✓ bagi ketujuh role di §7** | Bukan kejanggalan. Section 8 memberi "Export Laporan" ✓ kepada seluruh role, dan FR-19 mendaftar "Unduh — QR Code Ruangan" sebagai salah satu dari 13 keluaran |
| **SCR-E01 s/d E04 vs BR-159, BR-162, DD-44** | Cocok pada placeholder dua tingkat: SCR-E01 menandai kode 99, SCR-E02 menandai Ruangan placeholder. Yang tidak cocok adalah lingkup daftarnya (U-35) dan kode sub-lokasi (U-36) |
| **SCR-E05 vs Section 8 dan AC-04** | Cocok. "Kelola karakteristik ruangan" Admin/Inventaris/Sarpras ✓ di MRD; §7 sama persis; AC-04 menegaskan Auditor tetap `—` |
| **SCR-F02 dan F03 vs FR-10 alur tujuh tahap** | Cocok tahap demi tahap, termasuk larangan tahap 5 dan konfirmasi periode audit tahap 6 |
| **SCR-F04, F05, F06 vs BR-131 s/d BR-135** | Cocok. Panel penegas "Lokasi tercatat TIDAK berubah" ada di SCR-F04 dan diulang di §9.2 |
| **SCR-F08 vs BR-145 dan Kanal isi hibah** | Cocok: status asal Dihibahkan, nomor baru tertaut, riwayat lama tinggal sebagai arsip — ketiganya disebut di panel penegas |
| **SCR-F09 vs BR-20, BR-102, BR-143** | Cocok. "Sistem membuat baris pembatalan — riwayat lama tidak dihapus" |
| **K-09 pada SCR-G07, G08, G12** | Cocok. Tidak ada layar tanda tangan; kolom TTD Sarpras & Romo pada G07 dan Vendor, M&E, Sarpras pada G12 sesuai FR-19 dan BR-48 |
| **SCR-G09 vs BR-40, BR-42, NFR-05** | Cocok. §7 memberi G09 hanya kepada Inventaris; SPK dicatat sebagai field, bukan diterbitkan sistem; token berakhir bersama sesi. Yang kurang hanya BR-153 (U-50) |
| **SCR-G10 dan G11 vs FR-15 kewenangan** | Cocok. §7 memberi G10 hanya kepada Inventaris, Admin pun `—`. Yang bermasalah isi aturannya di MRD, bukan kewenangannya (U-52) |
| **Enam status PO di SCR-G03** | Daftarnya lengkap dan sama persis dengan FR-13. Yang hilang mekanisme perpindahannya (U-47) |
| **SCR-G04 vs "satu PO satu tenant satu vendor"** | Cocok. Panel penegasnya ada di §5, dan §9.2 menambahkan Error untuk aset lintas tenant |

---

## 6. Hal teknis yang menghemat waktu sesi 5

- **PRD sering memuat aturan yang tidak ada di `extracted_requirement.txt`.** Empat temuan
  sesi ini — U-41 (BR-154), U-43 (BR-155), U-48 (BR-47), U-50 (BR-153) — lahir dari
  `docs/prd/05-pemindahan-aset.md` dan `docs/prd/07-mitra-po-pemeliharaan.md`, bukan dari
  MRD. Pasal bernomor v9.1 ke atas kerap hanya lengkap di PRD. **Baca PRD modulnya, jangan
  hanya MRD.**
- **Nomor baris MRD dicari ulang tiap sesi.** Angka di handoff sesi 2 pernah salah seluruhnya
  dan sudah dikoreksi di tempatnya; `grep -n` selalu lebih murah daripada percaya catatan.
  Nomor yang dipakai sesi ini, diperiksa ulang dengan `grep -n` sesaat sebelum catatan ini
  ditutup: BR-20 baris 423, BR-70 baris 577, BR-165 baris 881, BR-175 baris 850,
  DD-50 baris 2708, FR-13 baris 1730, FR-14 baris 1756, FR-15 baris 1785, Section 8 baris
  2783. BR-153 tidak ada di MRD sama sekali — hanya di PRD-07. Draf pertama catatan ini
  menulis BR-20 di baris 692 dan BR-70 di baris 638; keduanya salah dan ketahuan hanya
  karena diperiksa, bukan karena terbaca janggal.
- **`UIB_COVERAGE.md` sudah dapat dipercaya untuk sel kosong.** Sebelas sel kosong §9.2 di
  Grup E–G diperiksa satu per satu terhadap salinan provenance: kesebelasnya nyata, tidak
  satu pun tertutup rujukan rentang. Alatnya benar setelah perbaikan sesi 3.
- **Sel kosong §7 Grup H tidak perlu diperiksa lagi.** AC-01 menutupnya; lihat §5 di atas.
- **Sunting `AUDIT_UIB.md` lewat skrip berjangkar.** Berkasnya kini **2.199 baris**. Skrip

  > **Koreksi 15 September 2026 (sesi 5).** **2.211**, bukan 2.199 — lihat koreksi di §1.
  > Sisa butir ini tetap berlaku.
  sesi ini memeriksa delapan jangkar lebih dulu, menolak menulis bila ada satu saja yang
  tidak cocok tepat satu kali, dan menolak jalan dua kali (ia memeriksa apakah `U-35` sudah
  ada). Hasilnya diperiksa ulang secara mekanis sesudahnya: 55 blok §6 berurutan menaik,
  55 baris tabel status, 55 "Catatan Penutupan", dan tidak ada tabel yang jumlah kolomnya
  tidak seragam.
- **Periksa pipa di dalam sel tabel.** Tiga baris sumber sesi ini mengutip teks yang memuat
  `|` dan akan memecah tabelnya. Ketahuan lewat penghitung kolom, bukan lewat mata.
- **Form GitHub memulihkan draf dari penyimpanan lokal dan mengabaikan parameter URL.**
  Membuka ulang tautan `?title=&body=` tidak menimpa draf yang sudah tersimpan di peramban —
  yang muncul draf lama, bukan isi parameter. Dua jebakan lain pada textarea badan issue:
  `ctrl+End` **tidak** memindahkan kursor ke akhir, sehingga ketikan tersisip di tengah badan
  dan memecah baris tabel Markdown; dan `ctrl+z` tidak mengembalikannya.

  Yang berhasil: set `value` textarea lewat setter native
  `HTMLTextAreaElement.prototype`, lalu kirim event `input` dan `change` agar kerangka
  kerja peramban GitHub menyadari perubahannya.

  ```js
  const setNative = (el, v) => {
    const proto = el instanceof HTMLTextAreaElement
      ? HTMLTextAreaElement.prototype
      : HTMLInputElement.prototype;
    Object.getOwnPropertyDescriptor(proto, 'value').set.call(el, v);
    el.dispatchEvent(new Event('input',  { bubbles: true }));
    el.dispatchEvent(new Event('change', { bubbles: true }));
  };
  ```

  Verifikasi isinya — panjang, awal, dan akhir — sebelum tombol ditekan.

- **Izin hapus berkas diminta di awal sesi dan diberikan.** `rm -f .git/HEAD.lock` berjalan
  dari VM jembatan.
- **Gembok git — tabel di handoff sesi 2 tetap berlaku.** `git --no-optional-locks` untuk
  perintah baca, `git add` aman tanpa bendera, `git commit` meninggalkan `HEAD.lock`.
- **Jangan percaya klaim hijau dari catatan — termasuk catatan ini.** Kesetiaan salinan
  provenance dibuktikan ulang sendiri di awal sesi, bukan diwarisi dari sesi 1, 2, dan 3.

---

## 7. Pertanyaan terbuka yang belum dijawab

Sesi berikutnya **tidak boleh** menjawabnya sendiri. Yang lama masih berlaku seluruhnya;
di bawah ini hanya yang lahir di sesi 4.

| No | Pertanyaan | Akibat bila belum dijawab |
| --- | --- | --- |
| U-42 | Bentuknya sudah diputuskan (D-5). Sisanya: kalimat pendamai K-01/K-02 vs BR-175 di PRD-05, dan U-23 sebagai prasyarat | Menghalangi checkpoint 2.10 dan 2.11 |
| U-35 | Apakah SCR-E01 disaring ke tenant aktif atau memuat deret global | Menghalangi Fase 3 sub-fase 3.4 |
| U-36 | Apakah kode dua digit sub-lokasi jadi field SCR-E04 atau dibangkitkan sistem | Menghalangi Fase 3 sub-fase 3.4; nomor ruangan permanen |
| U-40 | Apakah AC-03 diperluas ke SCR-F08, atau langkah dokumennya dipecah jadi layar sendiri | Menghalangi Fase 5 sub-fase 5.6 |
| U-43 | Apakah SCR-F07 memakai Master Peminjam sesuai BR-155, dan siapa menutup pinjamannya | Menghalangi Fase 5 sub-fase 5.5 |
| U-45 | Apakah SCR-F10 jadi Mobile-first atau dinyatakan dialog, bukan screen | Mengubah jumlah screen bila dijawab "dialog" |
| U-47 | Apakah tiga perpindahan status PO dituliskan, dan apakah Batalkan PO punya layar konfirmasi | Menghalangi Fase 6 sub-fase 6.6 |
| U-50 | Apakah umur sesi kerja tampil di SCR-G09, dan apakah pesan H01/H07 dibedakan | Menghalangi Fase 6 sub-fase 6.8 |
| U-52 | Apakah usulan vendor yang ditolak menerbitkan baris Daftar Tindak Lanjut | Menghalangi Fase 6 sub-fase 6.11. **Perbaikannya di PRD-07 lebih dulu**, bukan di Blueprint |
| U-53 | Daftar nilai status pembayaran PO | Menghalangi Fase 6 sub-fase 6.12. Tempatnya PRD-07 |
| U-54 | Pemetaan pola untuk SCR-H03 dan SCR-H07; apakah baris kolektif dipecah | Terkait U-20; keduanya soal pola untuk layar yang tidak sejenis |
| U-13 | Apakah Portal Vendor memakai berkas bahasa `lang/id/` yang sama | Pertanyaan baru yang dibawa Grup H; menyentuh ADR-0010 |

Dua koreksi dokumen yang menunggu di luar Blueprint: `docs/ROADMAP.md` §5.2 (U-46) dan
`docs/prd/07-mitra-po-pemeliharaan.md` (U-52).

---

## 8. Cakupan sesi 5

Grup I, J, K, L — 40 layar. Empat hal dari sesi ini yang jatuh ke sana:

- **U-05** — sisi Sarpras pada "penghapusan" dan "master data" belum diperiksa. Sisi Grup G
  sudah ditambahkan sebagai bukti di sesi ini: SCR-G14 dirender `L` bagi Sarpras padahal §1
  melarang layar sesi kerja vendor muncul baginya.
- **U-44** — pengecualian mutlak BR-165 pada **penghapusan** diperiksa di Grup J. Sisi
  hibahnya sudah tercatat.
- **U-35** — SCR-L15 Master Lokasi Utama adalah pasangan SCR-E01 di §10.1. Dua layar untuk
  satu master; pembagian perannya diperiksa dari sisi Grup L.
- **Sel kosong §9.2 di Grup I, J, L**: `SCR-I04`, `SCR-I07`, `SCR-I14`, `SCR-I15`, `SCR-J02`,
  `SCR-J03`, `SCR-J05`, `SCR-L05`, `SCR-L08`, `SCR-L10`, `SCR-L11`, `SCR-L12`, `SCR-L13`,
  `SCR-L14`, `SCR-L15`. Belum diverifikasi. Pola U-38 dan U-39 tersedia sebagai preseden
  pemecahannya.

---

## 9. Keadaan repositori saat sesi ditutup

| Hal | Keadaan |
| --- | --- |
| Remote | `https://github.com/timotiushadi/claude-inventaris-yakobus.git` |
| Default branch | `main` di `0e36425` saat sesi dimulai |
| Branch kerja | `audit/uib-sesi-04-grup-e-h` |
| Issue | `#21` |
| Commit | Dua, dipisah per maksud: register temuan · catatan serah-terima |

`git add` dijalankan dengan path eksplisit, tidak pernah `-A` — `docs/PARALLEL_SESSIONS.md`
§Aturan no. 4.

Lingkungan agent tidak punya kredensial GitHub. `git push` dari Windows; issue, PR, dan merge
lewat panel browser yang sudah login. Kata kunci penutup issue di GitHub hanya bahasa
Inggris — pakai `Closes #21`, bukan "Menutup #21".

---

## 10. Aturan kerja yang berlaku

Tidak berubah, dan terbukti berguna lagi:

- Kumpulkan pertanyaan terbuka **sebelum** mulai, sajikan untung-ruginya, tunggu jawaban.
  Empat pertanyaan sesi ini mengubah bentuk keluaran: tanpa D-1 dan D-2, sebelas sel kosong
  akan jadi satu baris tanpa beda, dan tiga temuan akan ditulis dua kali dengan kata lain.
- Menemukan konflik antar dokumen: **STOP, laporkan, jangan mengarang aturan** (ROADMAP §22).
  U-52 adalah contohnya — MRD bertentangan dengan dirinya sendiri, dan sesi ini berhenti di
  pelaporan.
- Dokumen sumber tidak menjawab sesuatu: **katakan, jangan diisi sendiri.** U-53 adalah
  contohnya.
- Commit dipisah per maksud.
- ADR Accepted dan `FOUNDATION.md` tidak dibuka ulang.
- Temuan tidak pernah dihapus; yang berubah hanya statusnya, disertai tanggal dan alasan.
- Satu sesi memegang giliran git pada satu waktu (`docs/PARALLEL_SESSIONS.md`).
