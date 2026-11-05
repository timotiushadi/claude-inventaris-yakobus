<?php

namespace App\Models;

use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Satuan pelayanan yang memiliki asetnya sendiri: Paroki SY, Kapel JP, Stasi AG.
 *
 * Tidak punya parent_id — BR-167 melarang pewarisan hak dari hierarki tenant.
 *
 * @property string $id
 * @property string $code
 * @property string $name
 * @property string $type
 * @property string $color_token
 * @property string|null $address alamat Penerbit lembar PO (boleh baris baru; 6.6c); hanya ditulis TenantIdentitySeeder
 * @property string|null $phone telepon Penerbit lembar PO (6.6c)
 * @property string|null $logo_path relatif ke `public/`, pola `images/tenant-logos/{kode}.png`; diperiksa saat dibaca (6.6c)
 * @property bool $is_active
 * @property Carbon|null $deleted_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['code', 'name', 'type', 'color_token', 'address', 'phone', 'logo_path', 'is_active'])]
class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * Pemberian role pengguna pada tenant ini.
     *
     * @return HasMany<UserTenantRole, $this>
     */
    public function userTenantRoles(): HasMany
    {
        return $this->hasMany(UserTenantRole::class);
    }
}
