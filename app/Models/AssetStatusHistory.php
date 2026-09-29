<?php

namespace App\Models;

use App\Enums\AssetStatusChangeSource;
use App\Models\Concerns\AppendOnly;
use App\Models\Concerns\BelongsToTenant;
use App\Support\Assets\AssetStatusChanger;
use Database\Factories\AssetStatusHistoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Riwayat status aset, hanya-tambah (BR-20, BR-21, DD-04, S-04), SCR-C14,
 * checkpoint 4.4a. Satu baris per perubahan status. Aset baru tidak punya
 * baris awal; linimasa dimulai dari perubahan pertama.
 *
 * Penulis satu-satunya adalah {@see AssetStatusChanger},
 * yang menulis baris ini dan memperbarui `assets.master_status_id` dalam satu
 * transaksi. Yang dilindungi: trait {@see AppendOnly} (ubah/hapus ditolak di
 * event model, plus builder khusus yang menolak update/delete massal) dan
 * tidak adanya rute ubah atau hapus. Kunci asing RESTRICT hanya menjaga
 * induknya (aset, status, pengguna) dari terhapus, bukan baris riwayat ini;
 * `saveQuietly`, `DB::table()`, dan `truncate` tetap lolos dan ditutup lewat
 * review. `fiscal_year` dihitung memakai zona WIB (ADR-0007 D-02).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $asset_id
 * @property string $from_status_id
 * @property string $to_status_id
 * @property AssetStatusChangeSource $source_type
 * @property string|null $source_id transaksi pemicu; kosong untuk perubahan manual
 * @property string|null $note wajib untuk perubahan manual
 * @property int $fiscal_year
 * @property string $changed_by
 * @property Carbon $created_at
 * @property-read Asset $asset
 * @property-read MasterStatus $fromStatus
 * @property-read MasterStatus $toStatus
 * @property-read User $changer
 */
#[Fillable(['asset_id', 'from_status_id', 'to_status_id', 'source_type', 'source_id', 'note', 'fiscal_year', 'changed_by'])]
class AssetStatusHistory extends Model
{
    /** @use HasFactory<AssetStatusHistoryFactory> */
    use AppendOnly, BelongsToTenant, HasFactory, HasUuids;

    /**
     * Tabel ini hanya-tambah: hanya created_at yang diisi.
     */
    public const UPDATED_AT = null;

    protected $table = 'asset_status_histories';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source_type' => AssetStatusChangeSource::class,
            'fiscal_year' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Asset, $this>
     */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    /**
     * @return BelongsTo<MasterStatus, $this>
     */
    public function fromStatus(): BelongsTo
    {
        return $this->belongsTo(MasterStatus::class, 'from_status_id')->withTrashed();
    }

    /**
     * @return BelongsTo<MasterStatus, $this>
     */
    public function toStatus(): BelongsTo
    {
        return $this->belongsTo(MasterStatus::class, 'to_status_id')->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function changer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
