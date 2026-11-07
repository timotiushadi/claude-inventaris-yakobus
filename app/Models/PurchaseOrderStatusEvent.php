<?php

namespace App\Models;

use App\Enums\PurchaseOrderStatus;
use App\Exceptions\PurchaseOrderException;
use App\Models\Concerns\AppendOnly;
use App\Models\Concerns\BelongsToTenant;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use App\Support\PurchaseOrders\PurchaseOrderWriter;
use Database\Factories\PurchaseOrderStatusEventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Jejak perubahan status Purchase Order, hanya-tambah (BR-20, S-04, K-6), checkpoint 6.5a. Satu baris per
 * perubahan: event pertama (null -> draft) ditulis {@see PurchaseOrderWriter}, selebihnya
 * {@see PurchaseOrderLifecycle}. Dilindungi {@see AppendOnly} (ubah/hapus ditolak, builder khusus menolak
 * massal); `saveQuietly`, `DB::table()`, dan `truncate` ditutup lewat review. `work_session_id` (pelaku vendor,
 * ADR-0013 butir 15) punya kunci asing RESTRICT ke `work_sessions` sejak 6.7a. `tenant_id` diisi dari konteks lalu DICOCOKKAN dengan
 * tenant PO (tidak pernah mengadopsi, ADR-0001).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $purchase_order_id
 * @property PurchaseOrderStatus|null $from_status null pada event pertama
 * @property PurchaseOrderStatus $to_status
 * @property string|null $note alasan batal (6.6)
 * @property string|null $actor_user_id
 * @property string|null $work_session_id pelaku vendor (kunci asing sejak 6.7a); null untuk pelaku pengguna
 * @property Carbon $created_at
 * @property-read PurchaseOrder $purchaseOrder
 * @property-read User|null $actor
 * @property-read WorkSession|null $workSession
 */
#[Fillable(['purchase_order_id', 'from_status', 'to_status', 'note', 'actor_user_id', 'work_session_id'])]
class PurchaseOrderStatusEvent extends Model
{
    /** @use HasFactory<PurchaseOrderStatusEventFactory> */
    use AppendOnly, BelongsToTenant, HasFactory, HasUuids;

    /**
     * Tabel ini hanya-tambah: hanya created_at yang diisi.
     */
    public const UPDATED_AT = null;

    protected $table = 'purchase_order_status_events';

    protected static function booted(): void
    {
        static::creating(function (PurchaseOrderStatusEvent $event): void {
            $orderTenantId = PurchaseOrder::query()->withoutGlobalScopes()
                ->whereKey($event->getAttribute('purchase_order_id'))->value('tenant_id');

            if ($orderTenantId !== null && $event->getAttribute('tenant_id') !== $orderTenantId) {
                throw PurchaseOrderException::tenantMismatch();
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_status' => PurchaseOrderStatus::class,
            'to_status' => PurchaseOrderStatus::class,
        ];
    }

    /**
     * @return BelongsTo<PurchaseOrder, $this>
     */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    /**
     * Sesi Kerja Vendor pelaku event ini (ADR-0013 butir 15); null bila pelakunya pengguna.
     *
     * @return BelongsTo<WorkSession, $this>
     */
    public function workSession(): BelongsTo
    {
        return $this->belongsTo(WorkSession::class);
    }
}
