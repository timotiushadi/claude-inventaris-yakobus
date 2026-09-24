<?php

namespace App\Models;

use App\Contracts\MasterData\AssetUsageProvider;
use App\Contracts\MasterData\MasterRecord;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\IsMasterData;
use Database\Factories\DivisionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Divisi Pengelola aset (BR-62, SCR-L14), checkpoint 3.4. Milik satu tenant.
 *
 * Kunci alami untuk {@see AssetUsageProvider}:
 * `name`. Mengganti nama membuat angka fixture terbaca nol sampai Fase 4
 * -- keterbatasan data contoh, bukan tabel aset sungguhan yang memakai id.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable(['name', 'is_active'])]
class Division extends Model implements MasterRecord
{
    /** @use HasFactory<DivisionFactory> */
    use BelongsToTenant, HasFactory, HasUuids, IsMasterData;

    protected $table = 'divisions';

    public function assetUsageKey(): string
    {
        return $this->name;
    }
}
