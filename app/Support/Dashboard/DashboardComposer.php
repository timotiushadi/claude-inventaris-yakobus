<?php

namespace App\Support\Dashboard;

use App\Contracts\Dashboard\DashboardDataProvider;
use App\Models\User;
use App\Support\Authorization\AbilityResolver;
use App\Support\Menu\MenuBuilder;

/**
 * Penyusun Dashboard (SCR-B01) per role -- checkpoint 2.11,
 * `docs/design/DASHBOARD_BLOCK_MAPPING.md` (Ratified 28 Agustus 2026).
 *
 * Memisahkan "data yang tersedia" ({@see DashboardDataProvider}, 2.10) dari
 * "blok mana yang boleh dilihat role apa, dalam urutan apa" -- pola sama
 * {@see MenuBuilder} di 2.9. Role didapat lewat
 * {@see AbilityResolver::role()}, BUKAN capability satu-per-satu: sebagian
 * blok (contoh: strip statistik Sekretariat) tetap tampil bagi role yang
 * tidak memegang capability modul terkait sama sekali (Sekretariat tidak
 * punya `asset.view`), karena dashboard adalah ringkasan tenant, bukan pintu
 * ke modul itu sendiri. Ini pengecualian yang disengaja dari pola
 * capability-driven MenuBuilder.
 *
 * Level 1 tiga bentuk berbeda tergantung role (bukan satu bentuk seragam):
 * - **Antrian gabungan lintas-sumber** (Inventaris/Admin/Sarpras) -- top 3
 *   dari beberapa {@see DashboardDataProvider} method sekaligus, diurutkan
 *   priority (urutan kategori) -> due_at -> id (`DASHBOARD_BLOCK_MAPPING.md`
 *   §Prinsip struktur).
 * - **Antrian tunggal yang sudah digabung providernya sendiri** (Romo, lewat
 *   {@see DashboardDataProvider::pendingSignatures()}) -- tinggal top 3.
 * - **Bukan antrian sama sekali** (Bendahara: nilai; Sekretariat: notifikasi;
 *   Auditor: sesi tertunda) -- satu blok data langsung, tanpa ranking.
 *
 * Level 2/3 murni deklaratif: daftar kunci blok per role di {@see self::LEVEL_2}
 * / {@see self::LEVEL_3}. Kunci ini yang dipakai kontroler untuk memutuskan
 * deferred prop mana yang dikirim -- role yang tidak melihat suatu blok tidak
 * pernah memicu query/panggilan providernya (mencegah kerja sia-sia sekaligus
 * mencegah kebocoran data lewat prop yang tidak dirender).
 */
class DashboardComposer
{
    /**
     * @var array<string, list<string>>
     */
    private const LEVEL_2 = [
        'inventaris' => ['procurement_status', 'stock_opname_progress', 'child_item_due_dates', 'active_loans'],
        'admin' => ['procurement_status', 'stock_opname_progress', 'child_item_due_dates', 'active_loans'],
        'sarpras' => ['procurement_status', 'maintenance_queue'],
        'bendahara' => ['depreciation', 'maintenance_expense'],
        'auditor' => ['stock_opname_progress'],
        'sekretariat' => ['asset_statistics', 'value'],
        'romo' => ['value', 'asset_statistics'],
    ];

    /**
     * @var array<string, list<string>>
     */
    private const LEVEL_3 = [
        'inventaris' => ['asset_statistics', 'asset_counts'],
        'admin' => ['asset_statistics', 'asset_counts'],
        'sarpras' => ['room_characteristics', 'asset_statistics'],
        'bendahara' => ['report_shortcuts'],
        'auditor' => [],
        'sekretariat' => [],
        'romo' => [],
    ];

    public function __construct(
        protected AbilityResolver $abilityResolver,
        protected DashboardDataProvider $provider,
    ) {}

    /**
     * Kode role pengguna di tenant aktif, atau null bila tidak punya baris
     * role sama sekali -- dashboard kosong bagi kasus itu, bukan galat.
     */
    public function role(User $user): ?string
    {
        return $this->abilityResolver->role($user)?->code;
    }

    /**
     * @return list<string>
     */
    public function level2Blocks(?string $role): array
    {
        return self::LEVEL_2[$role] ?? [];
    }

    /**
     * @return list<string>
     */
    public function level3Blocks(?string $role): array
    {
        return self::LEVEL_3[$role] ?? [];
    }

    /**
     * Isi Level 1 -- bentuknya beda per role, lihat PHPDoc kelas ini.
     *
     * @return array{kind: string, items?: list<array<string, mixed>>, total?: int, data?: array<string, mixed>}
     */
    public function level1(?string $role): array
    {
        return match ($role) {
            'inventaris', 'admin' => $this->actionQueue([
                'audit_finding' => $this->provider->openAuditFindings(),
                'loan_overdue' => $this->provider->activeLoans()['overdue'],
                'vendor_proposal' => $this->provider->procurementQueue()['pending_vendor_proposals'],
                'follow_up' => $this->provider->procurementQueue()['unhandled_follow_ups'],
                'asset_draft' => $this->provider->pendingAssetDrafts(),
            ]),
            'sarpras' => $this->actionQueue([
                'po_signature' => $this->filterSignaturesByDocumentType('po_physical'),
                'loan_overdue' => $this->provider->activeLoans()['overdue'],
                'maintenance' => $this->flattenMaintenanceQueue(),
                'child_item' => $this->flattenChildItemDueDates(),
            ]),
            'romo' => $this->actionQueue(['signature' => $this->provider->pendingSignatures()]),
            'bendahara' => ['kind' => 'value', 'data' => $this->provider->assetValueSummary()],
            'sekretariat' => ['kind' => 'notifications', 'items' => $this->provider->recentNotifications()],
            'auditor' => ['kind' => 'single_row', 'items' => $this->provider->suspendedAuditSession()],
            default => ['kind' => 'empty'],
        };
    }

    /**
     * @return list<array{id: string, label: string, due_at: string|null, document_type?: string}>
     */
    private function filterSignaturesByDocumentType(string $documentType): array
    {
        return array_values(array_filter(
            $this->provider->pendingSignatures(),
            fn (array $signature): bool => $signature['document_type'] === $documentType,
        ));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function flattenMaintenanceQueue(): array
    {
        $queue = $this->provider->maintenanceQueue();

        return [...$queue['due_this_month'], ...$queue['recommended_routine_po'], ...$queue['overdue']];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function flattenChildItemDueDates(): array
    {
        $dueDates = $this->provider->childItemDueDates();

        return [...$dueDates['approaching'], ...$dueDates['overdue']];
    }

    /**
     * Gabung beberapa antrian berkategori jadi satu, urut priority (urutan
     * kategori diberikan) -> due_at (null di akhir) -> id -- tie-break stabil
     * (`DASHBOARD_BLOCK_MAPPING.md` §Prinsip struktur). Mengembalikan top 3
     * plus jumlah total untuk "Lihat semua N pekerjaan".
     *
     * @param  array<string, list<array<string, mixed>>>  $categorizedItems
     * @return array{kind: string, items: list<array<string, mixed>>, total: int}
     */
    private function actionQueue(array $categorizedItems): array
    {
        $ranked = [];
        $categoryRank = 0;

        foreach ($categorizedItems as $items) {
            foreach ($items as $item) {
                $ranked[] = [$categoryRank, $item['due_at'] ?? '9999-99-99', $item['id'], $item];
            }
            $categoryRank++;
        }

        usort($ranked, fn (array $a, array $b): int => [$a[0], $a[1], $a[2]] <=> [$b[0], $b[1], $b[2]]);

        $merged = array_column($ranked, 3);

        return [
            'kind' => 'queue',
            'items' => array_slice($merged, 0, 3),
            'total' => count($merged),
        ];
    }
}
