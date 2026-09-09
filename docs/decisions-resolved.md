# Keputusan Terselesaikan — Q-01 s.d. Q-05

**Status:** Direkonstruksi 28 Agustus 2026, dari `docs/design/DESIGN_HISTORY.md` §8
("Resolved") dan §6. Dirujuk oleh `docs/design/DESIGN_HISTORY.md` §10 sebagai
berkas yang seharusnya ada tapi hilang (C9, `docs/CONTEXT_VALIDATION_CONFLICTS.md`).

> **Batasan rekonstruksi — baca sebelum memakai:** dialog asli Q-01–Q-05 (pertanyaan
> persis yang diajukan, dan alasan penuh di balik tiap jawaban) hidup di sesi
> _design tool_ yang terpisah dari repo ini dan **tidak bisa diakses lagi** (lihat
> `docs/design/DESIGN_HISTORY.md` §9 — filesystem tanpa git/shell). Yang tersedia
> di bawah hanyalah **jawaban final** yang sempat diringkas di §8, plus rekonstruksi
> topik pertanyaan dari konteks yang masih ada di §6/§7. Bila rekonstruksi topik di
> bawah ternyata salah baca, `DESIGN_HISTORY.md` §6 (untuk Q-01) adalah sumber yang
> lebih kuat; untuk Q-02–Q-05 tidak ada sumber lain yang lebih kuat — laporkan
> sebagai konflik baru bila muncul bukti yang bertentangan.

## Q-01 — Kardinalitas role per tenant

**Topik (direkonstruksi):** apakah satu user boleh punya lebih dari satu role
pada tenant yang sama.

**Jawaban:** **Satu** — `UNIQUE(user_id, tenant_id)`.

**Status kepastian:** Tinggi. Ini satu-satunya dari kelima keputusan yang
sumbernya terlacak eksplisit: `DESIGN_HISTORY.md` §6 mencatat "The user then
answered Q-01 with 'satu', reversing it" — membalik revisi 1 (union multi-role)
yang sebelumnya sempat frozen. Ditulis lengkap sebagai [ADR-0002](adr/0002-one-role-per-tenant.md).

## Q-02 — Moot di bawah Q-01

**Topik (direkonstruksi):** kemungkinan besar berkaitan dengan mekanisme
resolusi ability saat user punya **lebih dari satu** role per tenant (mis. union
vs prioritas role) — pertanyaan yang otomatis tidak relevan begitu Q-01 dijawab
"satu", karena tidak pernah ada lebih dari satu role untuk digabung.

**Jawaban:** Moot (tidak relevan) — konsekuensi langsung dari jawaban Q-01.

**Status kepastian:** Rendah untuk topik persisnya, tinggi untuk statusnya
(eksplisit tertulis "moot under Q-01" di §8).

## Q-03 — Perilaku sesi kedaluwarsa

**Topik (direkonstruksi):** apa yang terjadi pada pemilihan tenant aktif saat
sesi pengguna kedaluwarsa (expired) di tengah bekerja.

**Jawaban:** Sesi kedaluwarsa **kembali ke halaman login**; pemilihan tenant
aktif **diturunkan ulang** setelah login berikutnya (tidak dipulihkan dari state
lama, tidak diasumsikan sama dengan sebelum expired).

**Status kepastian:** Sedang. Kalimat jawaban di §8 cukup spesifik untuk
diimplementasikan apa adanya; topik pertanyaannya jelas dari kalimat jawaban itu
sendiri.

**Implikasi implementasi:** alur re-login setelah expired **harus** melewati
langkah pemilihan tenant (FR-21 tahap 3–4) seperti login pertama kali, bukan
jalur pintas yang mengasumsikan tenant terakhir.

## Q-04 — Cakupan status baca notifikasi

**Topik (direkonstruksi):** apakah status "sudah dibaca" pada notifikasi
bersifat per-user, atau dibagi (shared) dalam satu tenant/role.

**Jawaban:** **Per user** — status baca notifikasi diikat ke pengguna yang
membacanya, bukan ke tenant atau role.

**Status kepastian:** Sedang, sama seperti Q-03.

**Implikasi implementasi:** tabel/kolom status baca notifikasi butuh kunci ke
`user_id`, bukan hanya `tenant_id` — relevan untuk skema Pusat Notifikasi
(SCR-N03, di luar scope Phase 2 tapi perlu diperhitungkan sejak skema awal bila
notifikasi disentuh Phase 2 dalam bentuk apapun).

## Q-05 — Laravel Boost

**Topik (direkonstruksi):** apakah tooling Laravel Boost dipakai di proyek ini.

**Jawaban:** **Ya.**

**Status kepastian:** Tinggi untuk jawabannya (eksplisit "Laravel Boost yes" di
§8); topik pertanyaannya jelas tanpa perlu rekonstruksi karena Laravel Boost
sudah disebut sebagai bagian target stack di `DESIGN_HISTORY.md` §1.

---

## Yang tidak termasuk di sini

`DESIGN_HISTORY.md` §8 juga mendaftar lima isu **belum terselesaikan** (Q-06,
dan item A–E) — sengaja **tidak** dimasukkan ke berkas ini karena statusnya
memang belum ada jawaban, bukan hilang. Lihat `docs/design/DESIGN_HISTORY.md`
§8 langsung, dan `docs/CONTEXT_VALIDATION_CONFLICTS.md` C7/C8 untuk dua di
antaranya yang sedang diproses.
