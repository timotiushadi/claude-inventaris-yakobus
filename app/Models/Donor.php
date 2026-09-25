<?php

namespace App\Models;

use App\Contracts\MasterData\DonorVisibilityProvider;
use App\Contracts\MasterData\MasterRecord;
use App\Models\Concerns\IsMasterData;
use App\Models\Concerns\RecordsSharedMasterWrites;
use App\Support\MasterData\FixtureAssetUsageProvider;
use Database\Factories\DonorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Donatur (BR-151, FR-11), SCR-L10, checkpoint 3.5. Daftar tertutup bersama
 * seluruh tenant (tanpa `tenant_id`). Telepon dan alamat boleh kosong
 * (donasi anonim lazim).
 *
 * **Visibilitas** (bukan pengelolaan) dibatasi per tenant: SY melihat semua
 * baris, Stasi/Kapel hanya donatur yang pernah menyumbang aset ke tenant itu
 * -- lihat {@see DonorVisibilityProvider}. Sampai
 * data donasi aset sungguhan ada (Fase 4), jawabannya datang dari fixture per
 * tenant, jadi donatur yang baru dibuat oleh Stasi/Kapel bisa saja langsung
 * tidak terlihat lagi di tenant itu sendiri -- keterbatasan data contoh yang
 * sama seperti {@see FixtureAssetUsageProvider},
 * bukan bug.
 *
 * @property string $id
 * @property string $name
 * @property string|null $phone
 * @property string|null $address
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable(['name', 'phone', 'address', 'is_active'])]
class Donor extends Model implements MasterRecord
{
    /** @use HasFactory<DonorFactory> */
    use HasFactory, HasUuids, IsMasterData, RecordsSharedMasterWrites;

    public function assetUsageKey(): string
    {
        return $this->name;
    }
}
