<?php

namespace App\Models;

use App\Contracts\MasterData\MasterRecord;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\IsMasterData;
use Database\Factories\BorrowerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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
 * @property-read Tenant|null $internalTenant tenant sasaran (termasuk yang terhapus lunak)
 */
#[Fillable(['name', 'institution', 'phone', 'address', 'is_active', 'internal_tenant_id'])]
class Borrower extends Model implements MasterRecord
{
    /** @use HasFactory<BorrowerFactory> */
    use BelongsToTenant, HasFactory, HasUuids, IsMasterData;

    protected $table = 'borrowers';

    /**
     * Tenant sasaran Peminjam Internal. `withTrashed()`: tenant yang kelak terhapus lunak
     * tetap terbaca untuk penanda di layar (kodenya), bukan diam-diam menjadi null.
     *
     * @return BelongsTo<Tenant, $this>
     */
    public function internalTenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'internal_tenant_id')->withTrashed();
    }

    /**
     * Peminjam yang boleh menerima peminjaman BARU (5.5b, G-168 butir 1): bukan Internal,
     * atau tenant sasarannya aktif dan tidak terhapus lunak. Satu aturan, dua bentuk:
     * bentuk kueri ini dan {@see self::hasUsableLoanTarget()} per baris; test membandingkan
     * keduanya. Hanya berlaku untuk pencatatan pinjam; pengembalian tidak pernah memakainya (G-86).
     *
     * @param  Builder<static>  $query
     */
    public function scopeUsableAsLoanTarget(Builder $query): void
    {
        $query->where(function (Builder $usable): void {
            $usable->whereNull($this->qualifyColumn('internal_tenant_id'))
                ->orWhereIn($this->qualifyColumn('internal_tenant_id'), Tenant::query()->select('id')->where('is_active', true));
        });
    }

    /**
     * Padanan per baris dari {@see self::scopeUsableAsLoanTarget()}. Satu query bila Internal;
     * `Tenant` memakai SoftDeletes, jadi tenant terhapus lunak tidak ditemukan (ikut ditolak).
     */
    public function hasUsableLoanTarget(): bool
    {
        if ($this->internal_tenant_id === null) {
            return true;
        }

        return Tenant::query()->whereKey($this->internal_tenant_id)->where('is_active', true)->exists();
    }
}
