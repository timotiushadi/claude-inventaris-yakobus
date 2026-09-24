<?php

namespace App\Models;

use App\Contracts\MasterData\AssetUsageProvider;
use App\Contracts\MasterData\MasterRecord;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\IsMasterData;
use Database\Factories\WorkTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Jenis Pekerjaan pemeliharaan (BR-06), checkpoint 3.4. Milik satu tenant; tanpa layar (K-3).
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
class WorkType extends Model implements MasterRecord
{
    /** @use HasFactory<WorkTypeFactory> */
    use BelongsToTenant, HasFactory, HasUuids, IsMasterData;

    protected $table = 'master_work_types';

    public function assetUsageKey(): string
    {
        return $this->name;
    }
}
