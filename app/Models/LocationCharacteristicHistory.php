<?php

namespace App\Models;

use App\Http\Controllers\LocationCharacteristicController;
use App\Http\Controllers\RoomController;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Riwayat perubahan Ruangan, append-only (BR-22, DD-09), SCR-E06,
 * checkpoint 3.7. Linimasa hanya-tambah: perubahan karakteristik dan
 * perubahan nama Ruangan (BR-22), tanpa tombol ubah/hapus (S-04). Karena itu
 * tidak ada `updated_at`: baris yang sudah tercatat tidak pernah diubah.
 *
 * FK ke `location_id` (Ruangan), bukan ke satu baris karakteristik --
 * koreksi terhadap rancangan awal `database-schema.mmd`, lihat catatan di
 * migrasi `create_location_characteristic_histories_table`. `before_json`/
 * `after_json` merekam potret lengkap (seluruh karakteristik + nama), diisi
 * oleh {@see LocationCharacteristicController} dan
 * {@see RoomController} (perubahan nama).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $location_id
 * @property array<string, mixed> $before_json
 * @property array<string, mixed> $after_json
 * @property string $changed_by
 * @property Carbon $created_at
 * @property-read Location $location
 * @property-read User $changedBy
 */
#[Fillable(['tenant_id', 'location_id', 'before_json', 'after_json', 'changed_by'])]
class LocationCharacteristicHistory extends Model
{
    use HasUuids;

    /**
     * Tabel ini append-only: hanya created_at yang diisi.
     */
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'before_json' => 'array',
            'after_json' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * Pengguna yang melakukan perubahan ini.
     *
     * @return BelongsTo<User, $this>
     */
    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }

    /**
     * Ringkasan baris ini untuk linimasa SCR-E06, gaya "Kapasitas: 120 orang
     * → 150 orang" (contoh UI Blueprint). `after_json` menentukan bentuknya:
     * kunci `name` = perubahan nama Ruangan, kunci `characteristics` = hasil
     * Simpan di SCR-E05 (dibandingkan per id terhadap `before_json`).
     *
     * @return array<int, string>
     */
    public function describeChanges(): array
    {
        if (array_key_exists('name', $this->after_json)) {
            return ["Nama: {$this->before_json['name']} → {$this->after_json['name']}"];
        }

        /** @var array<int, array{id: string, name: string, quantity: string, unit: string, notes: string|null}> $before */
        $before = $this->before_json['characteristics'] ?? [];
        /** @var array<int, array{id: string, name: string, quantity: string, unit: string, notes: string|null}> $after */
        $after = $this->after_json['characteristics'] ?? [];

        $beforeById = collect($before)->keyBy('id');
        $afterById = collect($after)->keyBy('id');

        $lines = [];

        foreach ($afterById as $id => $row) {
            $previous = $beforeById->get($id);

            if ($previous === null) {
                $lines[] = "Tambah {$row['name']}: {$row['quantity']} {$row['unit']}";

                continue;
            }

            if ($previous['name'] !== $row['name']) {
                $lines[] = "Nama karakteristik: {$previous['name']} → {$row['name']}";
            }

            if ($previous['quantity'] !== $row['quantity'] || $previous['unit'] !== $row['unit']) {
                $lines[] = "{$row['name']}: {$previous['quantity']} {$previous['unit']} → {$row['quantity']} {$row['unit']}";
            }

            if (($previous['notes'] ?? null) !== ($row['notes'] ?? null)) {
                $lines[] = "{$row['name']}: keterangan diubah";
            }
        }

        foreach ($beforeById as $id => $row) {
            if (! $afterById->has($id)) {
                $lines[] = "Hapus {$row['name']}";
            }
        }

        return $lines === [] ? ['Tidak ada perubahan terbaca'] : $lines;
    }
}
