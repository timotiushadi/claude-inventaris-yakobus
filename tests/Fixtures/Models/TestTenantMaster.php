<?php

namespace Tests\Fixtures\Models;

use App\Contracts\MasterData\MasterRecord;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\IsMasterData;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Master bertenant khusus test (checkpoint 3.1) -- tanpa jejak penulisan
 * tabel bersama, karena tabelnya punya `tenant_id` (BR-180 hanya mengikat
 * tabel bersama).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property bool $is_active
 */
class TestTenantMaster extends Model implements MasterRecord
{
    use BelongsToTenant, HasUuids, IsMasterData;

    protected $table = 'test_tenant_masters';

    protected $fillable = ['name', 'is_active', 'tenant_id'];

    public function assetUsageKey(): string
    {
        return $this->name;
    }
}
