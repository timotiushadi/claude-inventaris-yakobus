<?php

namespace App\Contracts\Dashboard;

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
 * kontroler/komponen, sama seperti {@see MenuBuilder}
 * memisahkan "data yang tersedia" dari "yang boleh dilihat pengguna ini".
 *
 * @phpstan-type DashboardQueueItem array{id: string, label: string, due_at: string|null}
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
     * diaudit.
     *
     * @return array{rooms_audited: int, rooms_total: int}
     */
    public function stockOpnameProgress(): array;

    /**
     * Daftar Temuan Audit yang belum ditutup.
     *
     * @return list<DashboardQueueItem>
     */
    public function openAuditFindings(): array;

    /**
     * Daftar aset sedang dipinjamkan, beserta jumlah yang melewati tenggat
     * peminjaman.
     *
     * @return array{items: list<DashboardQueueItem>, overdue_count: int}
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
     * (Romo).
     *
     * @return list<DashboardQueueItem>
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
