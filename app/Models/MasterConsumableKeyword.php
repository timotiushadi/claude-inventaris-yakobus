<?php

namespace App\Models;

use App\Contracts\MasterData\MasterRecord;
use App\Models\Concerns\IsMasterData;
use App\Models\Concerns\RecordsSharedMasterWrites;
use Database\Factories\MasterConsumableKeywordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Kata kunci barang habis pakai -- sumber peringatan lunak saat nama Jenis
 * Barang cocok (BR-16, BR-178), SCR-L13. Tabel bersama seluruh tenant
 * (keputusan 3.2-B1).
 *
 * Tidak dirujuk baris lain mana pun: peringatan dicocokkan lewat teks, bukan
 * relasi. Karena itu kata kunci tidak pernah "dipakai" dan selalu boleh
 * dibuang.
 *
 * @property string $id
 * @property string $keyword
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable(['keyword', 'is_active'])]
class MasterConsumableKeyword extends Model implements MasterRecord
{
    /** @use HasFactory<MasterConsumableKeywordFactory> */
    use HasFactory, HasUuids, IsMasterData, RecordsSharedMasterWrites;

    public function assetUsageKey(): string
    {
        return $this->keyword;
    }

    /**
     * Aset tidak menyimpan rujukan ke kata kunci, jadi fixture pemakaian aset
     * tidak perlu -- dan tidak boleh -- ditanya.
     */
    protected function isUsedByAssets(): bool
    {
        return false;
    }
}
