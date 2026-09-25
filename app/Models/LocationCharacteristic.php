<?php

namespace App\Models;

use App\Http\Controllers\LocationCharacteristicController;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\IsMasterData;
use Database\Factories\LocationCharacteristicFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Karakteristik Ruangan (FR-03, BR-15, DD-09), SCR-E03/E05, checkpoint 3.7.
 * Catatan bebas isi tetap Ruangan (mis. Lampu Downlight, Ukuran, Pintu
 * Sliding) yang sengaja bukan aset (BR-15).
 *
 * Bukan master berkatalog ({@see IsMasterData}) --
 * tidak ada layar daftar tersendiri, tidak ada aktif/nonaktif, dan SCR-E05
 * tidak menyediakan tombol hapus baris. Perubahan isinya dicatat lengkap di
 * {@see LocationCharacteristicHistory} lewat {@see LocationCharacteristicController}
 * -- model ini sendiri tidak mencatat riwayat (BR-22 dipenuhi di controller,
 * karena satu Simpan mencatat satu baris riwayat untuk seluruh tabel milik
 * satu Ruangan, bukan per baris karakteristik).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $location_id
 * @property string $name
 * @property float $quantity
 * @property string $unit
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Location $location
 */
#[Fillable(['location_id', 'name', 'quantity', 'unit', 'notes'])]
class LocationCharacteristic extends Model
{
    /** @use HasFactory<LocationCharacteristicFactory> */
    use BelongsToTenant, HasFactory, HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }
}
