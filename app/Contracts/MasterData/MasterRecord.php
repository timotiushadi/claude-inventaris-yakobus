<?php

namespace App\Contracts\MasterData;

use App\Models\Concerns\IsMasterData;

/**
 * Baris master yang mengikuti pola dasar checkpoint 3.1 -- dipenuhi lewat
 * trait {@see IsMasterData}, yang mewajibkan interface ini dipasang.
 *
 * Ada supaya kode umum (buang massal, controller master) bisa menyebut
 * tipenya tanpa bergantung pada trait.
 */
interface MasterRecord
{
    public function assetUsageKey(): string;

    public function isInUse(): bool;

    public function discard(): void;

    public function deactivate(): void;

    public function reactivate(): void;
}
