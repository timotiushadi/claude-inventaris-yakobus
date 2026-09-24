<?php

namespace App\Models;

use App\Contracts\MasterData\MasterRecord;
use App\Models\Concerns\HasStableCode;
use App\Models\Concerns\IsMasterData;
use App\Models\Concerns\RecordsSharedMasterWrites;
use Database\Factories\MasterUnitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Satuan Hitung -- daftar tertutup bersama seluruh tenant (BR-177, DD-51),
 * SCR-L06. Dipilih kategori (L1/L2, BR-174), tidak diketik bebas.
 *
 * Satuan yang masih dipilih kategori (Induk maupun Sub) tidak dapat dibuang
 * (BR-09) -- lihat {@see isUsedByOtherMasters()}, sejak checkpoint 3.3a.
 *
 * @property string $id
 * @property string $code
 * @property string $name
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable(['code', 'name', 'is_active'])]
class MasterUnit extends Model implements MasterRecord
{
    /** @use HasFactory<MasterUnitFactory> */
    use HasFactory, HasStableCode, HasUuids, IsMasterData, RecordsSharedMasterWrites;

    public function assetUsageKey(): string
    {
        return $this->code;
    }

    /**
     * Dipilih kategori yang belum dibuang (BR-174).
     */
    protected function isUsedByOtherMasters(): bool
    {
        return MasterCategory::query()->where('master_unit_id', $this->id)->exists();
    }
}
