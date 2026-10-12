<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Support\Transfers\InterTenantTransferLedger;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Penghitung nomor perpindahan per tenant ASAL + tahun (ADR-0012 butir 10, G-153),
 * checkpoint 5.5a. Bertenant biasa (`BelongsToTenant`): hanya tenant asal yang
 * menerbitkan nomor, jadi hanya tenant itu yang perlu melihatnya.
 *
 * Tidak pernah dibuat atau diubah langsung; satu-satunya penulis adalah
 * {@see InterTenantTransferLedger}, yang mengambil barisnya dengan penguncian baris
 * di dalam transaksi. `last_number` hanya naik; nomor yang sudah commit lalu batal
 * menjadi nomor kosong permanen.
 *
 * @property string $id
 * @property string $tenant_id
 * @property int $year
 * @property int $last_number
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['year', 'last_number'])]
class InterTenantTransferCounter extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'inter_tenant_transfer_counters';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'last_number' => 'integer',
        ];
    }
}
