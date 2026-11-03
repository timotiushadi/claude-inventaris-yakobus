<?php

namespace App\Models;

use App\Enums\PurchaseOrderType;
use App\Models\Concerns\BelongsToTenant;
use App\Support\PurchaseOrders\PoNumberIssuer;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Penghitung nomor PO per tenant + jenis + tahun (ADR-0007 bagian 3, DD-48, G-194), checkpoint 6.5a.
 * Bertenant biasa (`BelongsToTenant`). Tidak pernah dibuat atau diubah langsung; satu-satunya penulis
 * adalah {@see PoNumberIssuer}, yang mengambil barisnya dengan penguncian baris di dalam transaksi.
 * `last_number` hanya naik; nomor yang sudah commit lalu gugur menjadi lubang permanen.
 *
 * @property string $id
 * @property string $tenant_id
 * @property PurchaseOrderType $po_type
 * @property int $year
 * @property int $last_number
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['po_type', 'year', 'last_number'])]
class PoNumberCounter extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'po_number_counters';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'po_type' => PurchaseOrderType::class,
            'year' => 'integer',
            'last_number' => 'integer',
        ];
    }
}
