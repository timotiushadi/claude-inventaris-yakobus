<?php

namespace App\Support\Assets;

use App\Models\Asset;
use App\Models\MasterStatus;

/**
 * Status yang boleh dipilih di dialog Ubah Status (SCR-C16): aktif, bukan
 * status sekarang, bukan milik proses. Satu definisi bersama Detail Aset dan
 * kartu hasil scan (SCR-D01).
 */
class ChangeableStatuses
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public static function for(Asset $asset): array
    {
        return MasterStatus::query()->where('is_active', true)->orderBy('name')->get()
            ->reject(fn (MasterStatus $status): bool => $status->is($asset->status) || $status->isOwnedByProcess())
            ->map(fn (MasterStatus $status): array => ['id' => $status->id, ...StatusBadgePayload::for($status)])
            ->values()->all();
    }
}
