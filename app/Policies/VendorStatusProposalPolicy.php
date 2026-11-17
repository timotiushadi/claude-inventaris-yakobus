<?php

namespace App\Policies;

use App\Models\User;
use App\Support\Authorization\AbilityResolver;

/**
 * Wewenang daftar baca-saja usulan status vendor yang menunggu lintas PO (IA 7.5, Q-E1 = B, checkpoint 6.10a; layar di 6.10b):
 * {@see self::viewAny()} = `vendor.status-proposal.approve` DAN `maintenance.view` -- hanya Inventaris. Setujui/Tolak tetap hanya di
 * tab Usulan Status Detail PO (`PurchaseOrderPolicy::decideStatusProposal`). Literal kapabilitas LANGSUNG di badan method
 * (ADR-0003 `Gate::after`, G-214).
 */
class VendorStatusProposalPolicy
{
    public function __construct(protected AbilityResolver $abilityResolver) {}

    public function viewAny(User $user): bool
    {
        return $this->abilityResolver->has($user, 'vendor.status-proposal.approve') && $this->abilityResolver->has($user, 'maintenance.view');
    }
}
