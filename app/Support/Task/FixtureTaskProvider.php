<?php

namespace App\Support\Task;

use App\Contracts\Task\TaskProvider;
use App\Models\AssetDraft;
use App\Support\Dashboard\FixtureDashboardProvider;
use App\Support\Tenancy\TenantContext;
use RuntimeException;

/**
 * Implementasi fixture {@see TaskProvider} -- ADR-0004 diperluas, checkpoint
 * 2.12. Aktif selama `TASK_DATA_SOURCE=fixture` (lihat
 * `App\Providers\AppServiceProvider`).
 *
 * Data statis, hidup di `database/fixtures/tasks/{KODE_TENANT}.php`, **beda
 * angka per tenant** secara sengaja -- pola sama
 * {@see FixtureDashboardProvider} (2.10): fixture
 * terindeks per tenant supaya test isolasi tenant bermakna sebelum Group C
 * berdiri. Berkas dimuat sekali per kode tenant dan disimpan di `$data`,
 * dikunci per kode -- bukan satu cache tunggal -- supaya provider tetap benar
 * kalau `TenantContext` berganti dalam siklus hidup instance yang sama.
 */
class FixtureTaskProvider implements TaskProvider
{
    /**
     * @var array<string, array<string, mixed>>
     */
    private array $data = [];

    public function __construct(
        protected TenantContext $tenantContext,
    ) {}

    /**
     * Sejak checkpoint 4.2a butir ini membaca draft sungguhan, bukan fixture
     * (keputusan pemilik proyek 25 September 2026): draft yang dibuat lebih
     * dari sebulan lalu (BR-123), tenant aktif saja lewat `TenantScope`.
     * Empat butir lain tetap fixture sampai modulnya lahir.
     */
    public function pendingAssetDrafts(): array
    {
        return array_values(AssetDraft::query()
            ->with('item')
            ->where('created_at', '<', now()->subMonthsNoOverflow(AssetDraft::STALE_AFTER_MONTHS))
            ->oldest()
            ->get()
            ->map(fn (AssetDraft $draft): array => [
                'id' => $draft->id,
                'label' => (string) __('ui.tasks.asset_draft_label', [
                    'name' => $draft->item->name ?? $draft->payload['name_note'] ?? __('ui.asset_drafts.unnamed'),
                ]),
                'due_at' => null,
            ])
            ->all());
    }

    public function suspendedAuditSession(): array
    {
        return $this->data()['suspended_audit_session'];
    }

    public function openAuditFindings(): array
    {
        return $this->data()['open_audit_findings'];
    }

    public function unhandledFollowUps(): array
    {
        return $this->data()['unhandled_follow_ups'];
    }

    public function pendingPoSignatures(): array
    {
        return $this->data()['pending_po_signatures'];
    }

    /**
     * @return array<string, mixed>
     */
    private function data(): array
    {
        $code = $this->tenantContext->tenant()->code;

        if (array_key_exists($code, $this->data)) {
            return $this->data[$code];
        }

        $path = database_path("fixtures/tasks/{$code}.php");

        if (! is_file($path)) {
            throw new RuntimeException(
                "Fixture tasks untuk tenant [{$code}] tidak ditemukan di "
                ."[{$path}]. Setiap tenant wajib punya berkas fixture sendiri "
                .'(ADR-0004) -- tidak ada fallback ke tenant lain.'
            );
        }

        return $this->data[$code] = require $path;
    }
}
