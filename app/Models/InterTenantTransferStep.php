<?php

namespace App\Models;

use App\Enums\InterTenantTransferStatus;
use App\Models\Concerns\AppendOnly;
use App\Models\Concerns\InvolvesTwoTenants;
use App\Support\Transfers\InterTenantTransferLedger;
use Database\Factories\InterTenantTransferStepFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Langkah catatan Buku Perpindahan Antar Tenant (ADR-0012 butir 8, G-158), checkpoint
 * 5.5a. HANYA-TAMBAH ({@see AppendOnly}, BR-20, S-04). Terisolasi lewat kolom salinan
 * `from_tenant_id`/`to_tenant_id` dengan scope yang sama dengan induknya
 * ({@see InvolvesTwoTenants}). Satu-satunya penulis: {@see InterTenantTransferLedger}.
 * Pelaku (`actor_id`) hanya untuk sisi asal: jangan dikirim ke payload sisi tujuan
 * (`users` adalah tabel bersama, G-159).
 *
 * @property string $id
 * @property string $inter_tenant_transfer_id
 * @property string $from_tenant_id
 * @property string $to_tenant_id
 * @property InterTenantTransferStatus $step
 * @property string $actor_id
 * @property Carbon $occurred_at
 * @property Carbon|null $created_at
 * @property-read InterTenantTransfer $transfer
 * @property-read User $actor
 */
#[Fillable(['inter_tenant_transfer_id', 'from_tenant_id', 'to_tenant_id', 'step', 'actor_id', 'occurred_at'])]
class InterTenantTransferStep extends Model
{
    /** @use HasFactory<InterTenantTransferStepFactory> */
    use AppendOnly, HasFactory, HasUuids, InvolvesTwoTenants;

    public const UPDATED_AT = null;

    protected $table = 'inter_tenant_transfer_steps';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'step' => InterTenantTransferStatus::class,
            'occurred_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<InterTenantTransfer, $this>
     */
    public function transfer(): BelongsTo
    {
        return $this->belongsTo(InterTenantTransfer::class, 'inter_tenant_transfer_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
