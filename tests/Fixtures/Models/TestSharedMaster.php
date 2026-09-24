<?php

namespace Tests\Fixtures\Models;

use App\Contracts\MasterData\MasterRecord;
use App\Models\Concerns\IsMasterData;
use App\Models\Concerns\RecordsSharedMasterWrites;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Master bersama khusus test (checkpoint 3.1) -- pemakai pertama
 * {@see IsMasterData} dan {@see RecordsSharedMasterWrites} sebelum master
 * konkret lahir di 3.2. Sengaja di tests/, sama alasannya dengan
 * {@see TenantedRecord}: tidak ada tabel semu yang ikut ke produksi.
 *
 * `used_by_other_master` meniru pemakaian antar-master (misalnya satuan
 * dipakai kategori) yang di master sungguhan diperiksa lewat relasi.
 *
 * @property string $id
 * @property string $code
 * @property string $name
 * @property bool $is_active
 * @property bool $used_by_other_master
 */
class TestSharedMaster extends Model implements MasterRecord
{
    use HasUuids, IsMasterData, RecordsSharedMasterWrites;

    protected $table = 'test_shared_masters';

    protected $fillable = ['code', 'name', 'is_active', 'used_by_other_master'];

    public function assetUsageKey(): string
    {
        return $this->code;
    }

    protected function isUsedByOtherMasters(): bool
    {
        return (bool) $this->used_by_other_master;
    }
}
