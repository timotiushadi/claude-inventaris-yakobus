<?php

namespace App\Support\Task;

use App\Contracts\Task\TaskProvider;
use App\Models\User;
use App\Support\Authorization\AbilityResolver;
use App\Support\Dashboard\DashboardComposer;

/**
 * Penyusun Tugas Saya (SCR-B02) per role -- checkpoint 2.12, UI Blueprint
 * Grup B baris SCR-B02 dan AC-09.
 *
 * Memisahkan "data yang tersedia" ({@see TaskProvider}) dari "kategori mana
 * boleh dilihat role apa, dalam urutan apa" -- pola sama
 * {@see DashboardComposer} (2.11). Role didapat lewat
 * {@see AbilityResolver::role()}, bukan capability tindakan per baris:
 * modul yang menuntaskan setiap butir (finalisasi draft, tutup sesi audit,
 * tutup temuan, tutup tindak lanjut, unggah PO) belum dibangun, jadi
 * penyaringannya sementara statis per role di sini (keputusan pemilik
 * proyek, checkpoint 2.12) -- BUKAN pengecekan kapabilitas tindakan
 * sungguhan seperti yang disyaratkan UI Blueprint pada akhirnya.
 *
 * Berbeda dari Dashboard Level 1 (antrian gabungan dipotong top-3 sebagai
 * pratinjau): Tugas Saya ADALAH daftar penuhnya sendiri, jadi
 * {@see self::items()} tidak pernah memotong hasil gabungannya.
 *
 * Urutan kategori (`CATEGORY_ORDER`) mengikuti urutan butir persis di UI
 * Blueprint SCR-B02: draft aset, sesi audit, temuan audit, tindak lanjut, PO
 * menunggu tanda tangan.
 */
class TaskComposer
{
    /**
     * @var list<string>
     */
    private const CATEGORY_ORDER = [
        'asset_draft',
        'audit_session',
        'audit_finding',
        'follow_up',
        'po_signature',
    ];

    /**
     * @var array<string, list<string>>
     */
    private const ROLE_CATEGORIES = [
        'admin' => ['asset_draft', 'audit_finding', 'follow_up'],
        'inventaris' => ['asset_draft', 'audit_finding', 'follow_up'],
        'sarpras' => ['po_signature'],
        'auditor' => ['audit_session'],
    ];

    public function __construct(
        protected AbilityResolver $abilityResolver,
        protected TaskProvider $provider,
    ) {}

    /**
     * Kode role pengguna di tenant aktif, atau null bila tidak punya baris
     * role sama sekali.
     */
    public function role(User $user): ?string
    {
        return $this->abilityResolver->role($user)?->code;
    }

    /**
     * Kategori mana yang tampil bagi role ini, dalam urutan
     * {@see self::CATEGORY_ORDER}. Role yang tidak dikenal (termasuk
     * Bendahara/Sekretariat/Romo -- SCR-B02 memang tidak dirender bagi
     * mereka, AC-09) tidak punya kategori sama sekali.
     *
     * @return list<string>
     */
    public function categoriesForRole(?string $role): array
    {
        $allowed = self::ROLE_CATEGORIES[$role] ?? [];

        return array_values(array_filter(
            self::CATEGORY_ORDER,
            fn (string $category): bool => in_array($category, $allowed, true),
        ));
    }

    /**
     * Gabungkan kategori-kategori yang berlaku bagi role ini jadi satu daftar
     * terurut kategori -> due_at (null di akhir) -> id -- tie-break stabil,
     * pola sama {@see DashboardComposer::actionQueue()}.
     * Setiap baris membawa `category` supaya kontroler dapat menautkannya ke
     * layar yang tepat.
     *
     * @return array{items: list<array{id: string, label: string, due_at: string|null, category: string}>, total: int}
     */
    public function items(?string $role): array
    {
        $categories = $this->categoriesForRole($role);

        $ranked = [];

        foreach ($categories as $rank => $category) {
            foreach ($this->itemsForCategory($category) as $item) {
                $ranked[] = [
                    $rank,
                    $item['due_at'] ?? '9999-99-99',
                    $item['id'],
                    [...$item, 'category' => $category],
                ];
            }
        }

        usort($ranked, fn (array $a, array $b): int => [$a[0], $a[1], $a[2]] <=> [$b[0], $b[1], $b[2]]);

        $merged = array_column($ranked, 3);

        return [
            'items' => $merged,
            'total' => count($merged),
        ];
    }

    /**
     * @return list<array{id: string, label: string, due_at: string|null}>
     */
    private function itemsForCategory(string $category): array
    {
        return match ($category) {
            'asset_draft' => $this->provider->pendingAssetDrafts(),
            'audit_session' => $this->provider->suspendedAuditSession(),
            'audit_finding' => $this->provider->openAuditFindings(),
            'follow_up' => $this->provider->unhandledFollowUps(),
            'po_signature' => $this->provider->pendingPoSignatures(),
            default => [],
        };
    }
}
