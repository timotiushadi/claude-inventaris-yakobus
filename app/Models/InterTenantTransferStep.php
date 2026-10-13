<?php

namespace App\Models;

use App\Enums\InterTenantTransferSide;
use App\Enums\InterTenantTransferStatus;
use App\Exceptions\InterTenantTransferException;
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
 * Penulis langkah = tenant sisi pemilik langkahnya (checkpoint 5.6a, G-171,
 * {@see InterTenantTransferStatus::writerSide()}): Pinjam seluruhnya sisi asal; pada Hibah
 * `terbit_di_tujuan` dan `selesai` ditulis tenant TUJUAN, selebihnya tenant asal. Kolom
 * salinan `from_tenant_id`/`to_tenant_id` wajib sama dengan induknya.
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
     * Tenant aktif harus tenant sisi pemilik langkah ini menurut jenis induknya. Induk dibaca
     * lewat scope dua sisi: tenant ketiga tidak melihatnya dan ditolak.
     *
     * @throws InterTenantTransferException
     */
    protected function assertCreatableBy(string $activeTenantId): void
    {
        $parent = InterTenantTransfer::query()
            ->whereKey($this->inter_tenant_transfer_id)
            ->first(['id', 'type', 'from_tenant_id', 'to_tenant_id']);

        if ($parent === null) {
            throw InterTenantTransferException::parentNotVisible();
        }

        if ($parent->from_tenant_id !== $this->from_tenant_id || $parent->to_tenant_id !== $this->to_tenant_id) {
            throw InterTenantTransferException::childTenantsMismatch();
        }

        $side = $this->step->writerSide($parent->type);

        if ($side === null) {
            throw InterTenantTransferException::stepNotForType($this->step, $parent->type);
        }

        $writerTenantId = $side === InterTenantTransferSide::Asal ? $parent->from_tenant_id : $parent->to_tenant_id;

        if ($writerTenantId !== $activeTenantId) {
            throw InterTenantTransferException::stepWrongSide($this->step, $side);
        }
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
