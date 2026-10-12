<?php

namespace App\Models;

use App\Contracts\MasterData\MasterRecord;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\IsMasterData;
use Database\Factories\BorrowerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Peminjam (BR-148, BR-155, DD-30, DD-40, SCR-L11), checkpoint 3.4. Milik satu tenant; seluruh isian wajib.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string|null $internal_tenant_id tenant sasaran bila Peminjam "Internal -- Tenant [Kode]" (BR-155, G-164); validasi di Master Peminjam (5.5a tahap 2)
 * @property string $name
 * @property string $institution
 * @property string $phone
 * @property string $address
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable(['name', 'institution', 'phone', 'address', 'is_active', 'internal_tenant_id'])]
class Borrower extends Model implements MasterRecord
{
    /** @use HasFactory<BorrowerFactory> */
    use BelongsToTenant, HasFactory, HasUuids, IsMasterData;

    protected $table = 'borrowers';
}
