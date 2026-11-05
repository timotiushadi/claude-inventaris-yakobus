<?php

namespace App\Models;

use App\Contracts\MasterData\MasterRecord;
use App\Models\Concerns\IsMasterData;
use App\Models\Concerns\RecordsSharedMasterWrites;
use App\Policies\PartnerPolicy;
use Database\Factories\PartnerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Mitra -- Supplier/Vendor/Keduanya (BR-152, FR-11), SCR-L09, checkpoint 3.5.
 * Daftar tertutup bersama seluruh tenant (tanpa `tenant_id`).
 *
 * Hanya Mitra berperan Vendor atau Keduanya yang mendapat sesi kerja & token
 * akses (FR-11) -- fitur itu milik modul Pemeliharaan (fase lain), tidak
 * dibangun di sini.
 *
 * **Pengelolaan dibatasi Admin tenant SY saja (BR-152)** -- lihat
 * {@see PartnerPolicy}. Tenant lain hanya membaca
 * (`master.reference.view`).
 *
 * @property string $id
 * @property string $name nama perusahaan
 * @property string $role supplier|vendor|both
 * @property string|null $work_category wajib bila $role vendor/both (divalidasi di request)
 * @property string $bank_account
 * @property string $contact_pic
 * @property string|null $phone telepon Mitra, teks bebas maks 30, opsional (6.6c); tercetak "Telp : ..." di lembar PO
 * @property string $address
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable(['name', 'role', 'work_category', 'bank_account', 'contact_pic', 'phone', 'address', 'is_active'])]
class Partner extends Model implements MasterRecord
{
    /** @use HasFactory<PartnerFactory> */
    use HasFactory, HasUuids, IsMasterData, RecordsSharedMasterWrites;

    public const ROLE_SUPPLIER = 'supplier';

    public const ROLE_VENDOR = 'vendor';

    public const ROLE_BOTH = 'both';

    /**
     * Mitra yang boleh dipilih untuk Draft PO baru (D-3, G-192): peran Vendor atau Keduanya, aktif, belum dibuang
     * (`SoftDeletes` menyaring yang dibuang). Satu aturan, dua bentuk: bentuk kueri ini dan
     * {@see self::isEligibleForPurchaseOrder()} per baris; test membandingkan keduanya dengan penulis Draft.
     *
     * @param  Builder<static>  $query
     */
    public function scopeEligibleForPurchaseOrder(Builder $query): void
    {
        $query->where($this->qualifyColumn('is_active'), true)
            ->whereIn($this->qualifyColumn('role'), [self::ROLE_VENDOR, self::ROLE_BOTH]);
    }

    /**
     * Padanan per baris dari {@see self::scopeEligibleForPurchaseOrder()}; tanpa query. Instans yang dibuang
     * lunak ikut ditolak (padanan penyaring `SoftDeletes` pada bentuk kueri).
     */
    public function isEligibleForPurchaseOrder(): bool
    {
        return ! $this->trashed()
            && $this->is_active
            && in_array($this->role, [self::ROLE_VENDOR, self::ROLE_BOTH], true);
    }
}
