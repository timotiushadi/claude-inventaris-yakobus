<?php

namespace Tests\Concerns;

use App\Enums\PurchaseOrderStatus;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Models\WorkSession;
use App\Support\WorkSessions\IssuedWorkSessionLink;
use App\Support\WorkSessions\WorkSessionManager;
use Carbon\CarbonImmutable;

/**
 * Dunia uji Sesi Kerja Vendor SQLite (checkpoint 6.7a): dunia Purchase Order ({@see BuildsPurchaseOrders}) ditambah
 * pembangun PO Terbit dan pembuka sesi lewat PENULIS RESMI ({@see WorkSessionManager}). Sesi sungguhan dibuat lewat
 * `openSession()`; bentuk baris khusus (tertutup, kedaluwarsa) lewat pabrik `WorkSession::factory()`.
 */
trait BuildsWorkSessions
{
    use BuildsPurchaseOrders;

    protected function manager(): WorkSessionManager
    {
        return app(WorkSessionManager::class);
    }

    /**
     * PO Terbit sungguhan (klaim lengkap, lewat inti Lifecycle) dengan satu aset.
     */
    protected function issuedPo(PurchaseOrderStatus $status = PurchaseOrderStatus::Terbit): PurchaseOrder
    {
        return $this->makeActivePo([$this->poAsset()], $status);
    }

    /**
     * Buka sesi lewat penulis resmi. Mengembalikan tautan ber-token (tampil sekali).
     */
    protected function openSession(PurchaseOrder $order, ?User $by = null, string $spk = 'SPK/001', ?string $sessionDate = null, ?CarbonImmutable $now = null): IssuedWorkSessionLink
    {
        return $this->manager()->open($order, $spk, $sessionDate, $by ?? $this->poUser('inventaris'), $now ?? CarbonImmutable::now('UTC'));
    }

    protected function freshSession(WorkSession $session): WorkSession
    {
        return WorkSession::query()->withoutGlobalScopes()->findOrFail($session->id);
    }
}
