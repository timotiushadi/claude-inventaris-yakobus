<?php

namespace App\Support\Assets\ChildItems;

use App\Enums\DueState;

/**
 * Hasil penilaian tenggat oleh {@see DueStatus}.
 *
 * `days` bertanda: positif = sisa hari, 0 = jatuh tempo hari ini, negatif =
 * terlambat sekian hari. Null bila tidak ada tenggat aktif.
 */
final readonly class DueEvaluation
{
    public function __construct(
        public DueState $state,
        public ?int $days,
    ) {}
}
