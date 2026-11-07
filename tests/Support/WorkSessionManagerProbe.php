<?php

namespace Tests\Support;

use App\Enums\WorkSessionCloseReason;
use App\Enums\WorkSessionEventType;
use App\Models\User;
use App\Models\WorkSession;
use App\Support\WorkSessions\WorkSessionManager;
use Carbon\CarbonInterface;
use RuntimeException;

/**
 * Subkelas test untuk {@see WorkSessionManager} (checkpoint 6.7a): (1) menunjuk satu jenis event yang melempar SESUDAH baris
 * sesi ditulis, untuk membuktikan atomisitas (rollback seluruh transaksi) dengan penulis SUNGGUHAN, bukan mata-mata tanpa
 * tulisan DB; (2) melewati pencarian sesi lama sehingga INSERT langsung menabrak UNIQUE slot (bukti lapis terakhir M105 lewat
 * pesan ASLI MySQL).
 */
class WorkSessionManagerProbe extends WorkSessionManager
{
    public ?WorkSessionEventType $failOn = null;

    /** Lewati pencarian sesi lama: UNIQUE slot menjadi satu-satunya penjaga. */
    public bool $skipOpenLookup = false;

    protected function recordEvent(WorkSession $session, WorkSessionEventType $type, ?User $actor, ?WorkSessionCloseReason $reason, CarbonInterface $at): void
    {
        if ($this->failOn === $type) {
            throw new RuntimeException("Kegagalan buatan saat menulis event [{$type->value}].");
        }

        parent::recordEvent($session, $type, $actor, $reason, $at);
    }

    protected function findOpenSessionId(string $orderId): ?string
    {
        return $this->skipOpenLookup ? null : parent::findOpenSessionId($orderId);
    }
}
