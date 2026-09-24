<?php

namespace App\Contracts\Dashboard;

use App\Support\Dashboard\DashboardComposer;
use App\Support\Dashboard\FixtureDashboardProvider;
use App\Support\Menu\MenuBuilder;

/**
 * Kontrak sumber data Dashboard (SCR-B01, FR-18) -- ADR-0004 "Fixture
 * Provider Boundary", checkpoint 2.10.
 *
 * Group C (aset, transaksi, PO, dst.) belum ada di fase ini, tapi Dashboard
 * harus bisa dirender di checkpoint 2.11. Interface ini adalah batas eksplisit
 * antara komponen React dan sumber data sesungguhnya: React (2.11) hanya
 * pernah bicara dengan kontrak ini, tidak pernah tahu apakah jawabannya
 * berasal dari {@see FixtureDashboardProvider}
 * (sekarang) atau `DomainDashboardProvider` (ditulis saat Group C berdiri).
 *
 * Satu method per blok isi dashboard (PRD-11 FR-18 + tujuh blok tambahan di
 * `docs/design/DASHBOARD_BLOCK_MAPPING.md`) -- bukan satu method besar yang
 * mengembalikan semuanya sekaligus -- supaya 2.11 dapat memuat tiap blok
 * lewat Inertia deferred prop masing-masing tanpa endpoint baru (ADR-0004
 * menolak `DashboardBlockController` justru karena deferred props sudah
 * cukup).
 *
 * Setiap method di sini **tenant-scoped** lewat konteks tenant aktif yang
 * dipegang implementasinya sendiri (pola sama {@see
 * \App\Support\Authorization\AbilityResolver}) -- tidak menerima parameter
 * tenant maupun user/role. Penyaringan blok mana yang boleh dilihat role apa
 * (`DASHBOARD_BLOCK_MAPPING.md`) adalah keputusan 2.11 di lapisan
 * kontroler/komponen ({@see DashboardComposer}), sama
 * seperti {@see MenuBuilder} memisahkan "data yang tersedia" dari "yang boleh
 * dilihat pengguna ini".
 *
 * **Revisi 2.11** (dua celah ketahuan saat menyusun antrian Level 1 gabungan
 * lintas-sumber, checkpoint 2.10 sudah closed tapi belum ada domain provider
 * yang bergantung pada bentuk lama -- aman diubah): {@see self::activeLoans()}
 * pecah `overdue` jadi sublist sendiri (dulu cuma `overdue_count`);
 * {@see self::pendingSignatures()} tambah `document_type` per baris;
 * {@see self::stockOpnameProgress()} tambah `rooms_not_started`; method baru
 * {@see self::suspendedAuditSession()} untuk Auditor Level 1 yang sebelumnya
 * tidak punya sumber data sama sekali.
 *
 * @phpstan-type DashboardQueueItem array{id: string, label: string, due_at: string|null}
 * @phpstan-type DashboardSignatureQueueItem array{id: string, label: string, due_at: string|null, document_type: 'po_physical'|'inter_tenant_grant'|'audit_recap'|'disposal'}
 * @phpstan-type DashboardRoomRef array{id: string, name: string}
 */
interface DashboardDataProvider
{
    /**
     * Total nilai perolehan vs total nilai buku (jalur pembukuan).
     *
     * @return array{acquisition_value: int, book_value: int}
     */
    public function assetValueSummary(): array;

    /**
     * Penurunan nilai buku tahunan (mengikuti frekuensi perhitungan; tampilan
     * bulanan ditiadakan sejak MRD v7.0).
     *
     * @return array{year: int, amount: int}
     */
    public function annualBookDepreciation(): array;

    /**
     * Jumlah aset yang tidak disusutkan (bernominal 0 / nilai perolehan tidak
     * diketahui).
     */
    public function undepreciatedAssetCount(): int;

    /**
     * Jumlah aset dua angka: per set dan per biji (BR-75).
     *
     * @return array{sets: int, units: int}
     */
    public function assetCounts(): array;

    /**
     * Aset yang harus di-maintenance bulan berjalan, rekomendasi aset untuk
     * PO rutin, dan pengingat aset melewati batas waktu pemeliharaan.
     *
     * @return array{due_this_month: list<DashboardQueueItem>, recommended_routine_po: list<DashboardQueueItem>, overdue: list<DashboardQueueItem>}
     */
    public function maintenanceQueue(): array;

    /**
     * Tenggat Item Anak Tipe A yang mendekati/melewati jatuh tempo.
     *
     * @return array{approaching: list<DashboardQueueItem>, overdue: list<DashboardQueueItem>}
     */
    public function childItemDueDates(): array;

    /**
     * PO aktif per status, usulan status vendor menunggu persetujuan, dan
     * Daftar Tindak Lanjut belum ditangani.
     *
     * @return array{active_by_status: array<string, int>, pending_vendor_proposals: list<DashboardQueueItem>, unhandled_follow_ups: list<DashboardQueueItem>}
     */
    public function procurementQueue(): array;

    /**
     * Progres Periode Stock Opname berjalan: jumlah ruangan sudah/belum
     * diaudit, plus daftar ruangan yang belum dimulai (Auditor, Level 2
     * `DASHBOARD_BLOCK_MAPPING.md`).
     *
     * @return array{rooms_audited: int, rooms_total: int, rooms_not_started: list<DashboardRoomRef>}
     */
    public function stockOpnameProgress(): array;

    /**
     * Daftar Temuan Audit yang belum ditutup.
     *
     * @return list<DashboardQueueItem>
     */
    public function openAuditFindings(): array;

    /**
     * Sesi audit tertunda (suspended) milik pengguna, bila ada -- Auditor
     * Level 1 (`DASHBOARD_BLOCK_MAPPING.md`). Nol atau satu baris; list
     * dipakai (bukan nullable) supaya konsisten dengan method sejenis di
     * kontrak ini, bukan karena bisa lebih dari satu.
     *
     * @return list<DashboardQueueItem>
     */
    public function suspendedAuditSession(): array;

    /**
     * Daftar aset sedang dipinjamkan, beserta yang melewati tenggat
     * peminjaman sebagai sublist tersendiri -- dipakai Level 1 (antrian
     * campuran "peminjaman jatuh tempo") maupun Level 2 (daftar penuh),
     * pola sama {@see self::maintenanceQueue()} dan
     * {@see self::childItemDueDates()}.
     *
     * @return array{items: list<DashboardQueueItem>, overdue: list<DashboardQueueItem>}
     */
    public function activeLoans(): array;

    /**
     * Jumlah aset per kategori/Jenis Barang/ruangan, distribusi status, aset
     * bernilai buku 0, dan aset baru per bulan.
     *
     * @return array{by_category: array<string, int>, by_item_type: array<string, int>, by_room: array<string, int>, by_status: array<string, int>, zero_book_value_count: int, new_this_month: int}
     */
    public function assetStatistics(): array;

    /**
     * Perpindahan antar tenant berstatus Tertahan yang menyangkut tenant aktif
     * (BR-175) -- sisi tenant aktif saja (asal atau tujuan), tidak pernah
     * gabungan lintas tenant.
     *
     * @return list<array{id: string, label: string, direction: 'outgoing'|'incoming', counterpart_tenant_code: string}>
     */
    public function pendingTenantTransfers(): array;

    /**
     * Antrian Perlu Tanda Tangan (PO fisik, draft BA Hibah Antar Tenant, draft
     * BA Rekap Audit, draft BA Penghapusan) sebagai satu antrian gabungan
     * (Romo, lihat semua jenis). `document_type` per baris memungkinkan
     * peran lain menyaring sebagian saja -- Sarpras cuma boleh lihat baris
     * `po_physical` (`DASHBOARD_BLOCK_MAPPING.md`), TIDAK boleh melihat tiga
     * jenis lainnya yang bukan wewenangnya.
     *
     * @return list<DashboardSignatureQueueItem>
     */
    public function pendingSignatures(): array;

    /**
     * Notifikasi terbaru dalam bentuk ringkas (Sekretariat).
     *
     * @return list<array{id: string, message: string, created_at: string}>
     */
    public function recentNotifications(): array;

    /**
     * Draft aset menggantung di antrian Butuh Tindakan (Inventaris, Admin).
     *
     * @return list<DashboardQueueItem>
     */
    public function pendingAssetDrafts(): array;

    /**
     * Ringkasan pengeluaran pemeliharaan (Bendahara).
     *
     * @return array{period: string, total: int}
     */
    public function maintenanceExpenseSummary(): array;

    /**
     * Jalur penyusutan pajak (Bendahara) -- berdampingan dengan
     * {@see self::annualBookDepreciation()}, tidak pernah dijumlahkan menjadi
     * satu angka (FR-18).
     *
     * @return array{year: int, amount: int}
     */
    public function taxDepreciationTrack(): array;

    /**
     * Pintasan ke laporan (FR-19, Bendahara). Sama untuk fixture maupun
     * domain provider -- ini navigasi, bukan data yang bergantung pada
     * keberadaan Group C.
     *
     * @return list<array{key: string, label: string}>
     */
    public function reportShortcuts(): array;

    /**
     * Karakteristik ruangan yang perlu perhatian (Sarpras).
     *
     * @return list<array{id: string, room_name: string, note: string}>
     */
    public function roomCharacteristicsNeedingAttention(): array;
}
