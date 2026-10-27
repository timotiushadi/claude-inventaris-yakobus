<?php

namespace App\Support\Maintenance;

use App\Enums\MaintenanceDueState;

/**
 * Hasil penilaian {@see MaintenanceDueTiming}. `daysOverdue` terisi (paling sedikit 1) hanya saat
 * terlambat; `daysRemaining` terisi (0 = jatuh tempo hari ini) untuk Due, Upcoming, dan Later.
 * Keduanya null untuk `None`.
 */
final readonly class MaintenanceDueResult
{
    public function __construct(
        public MaintenanceDueState $state,
        public ?int $daysOverdue,
        public ?int $daysRemaining,
    ) {}
}
