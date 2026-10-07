<?php

namespace App\Models;

use App\Contracts\MasterData\DonorVisibilityProvider;
use App\Contracts\MasterData\MasterRecord;
use App\Models\Concerns\IsMasterData;
use App\Models\Concerns\RecordsSharedMasterWrites;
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
 * -- lihat {@see DonorVisibilityProvider}. Provider visibilitas itu masih
 * fixture per tenant (belum disambung ke `assets.donor_id`), jadi donatur yang
 * baru dibuat oleh Stasi/Kapel bisa saja langsung tidak terlihat lagi di
 * tenant itu sendiri -- keterbatasan data contoh, bukan bug. Pemakaian donatur
 * oleh aset (penolakan buang) sudah sungguhan lewat AssetUsageProvider.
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
}
