<?php

namespace App\Models;

use App\Contracts\MasterData\AssetUsageProvider;
use App\Contracts\MasterData\MasterRecord;
use App\Exceptions\LocationStructureException;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\IsMasterData;
use Database\Factories\LocationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Master Lokasi Utama & Ruangan (FR-03, BR-162), SCR-L15/E01/E02/E04,
 * checkpoint 3.6. Karakteristik Ruangan ({@see LocationCharacteristic})
 * dan QR ditambahkan checkpoint 3.7.
 *
 * - Lokasi Utama (level {@see self::LEVEL_UTAMA}): `parent_id` NULL, kode 2
 *   digit kelipatan sepuluh atau {@see self::CODE_UNKNOWN} (99, placeholder
 *   "Tidak Diketahui", BR-159). Pengelompokan saja -- tanpa `room_number`,
 *   `photo_path`, atau `qr_url` (FR-03).
 * - Ruangan (level {@see self::LEVEL_RUANGAN}): `parent_id` menunjuk baris
 *   Utama induknya, kode 2 digit sub-lokasi di bawah induk itu (unik per
 *   induk, DB `UNIQUE(parent_id, code)`). `room_number` dibentuk otomatis
 *   saat dibuat: `{kode tenant}-{kode induk}-{kode sendiri}` (FR-04, contoh
 *   `SY-30-10`) dan tidak berubah lagi walau nama/foto/status diubah --
 *   nomor resmi bukan sesuatu yang boleh bergeser diam-diam.
 *
 * **Keunikan kode Utama (kecuali 99) diperiksa di lapisan aplikasi**, bukan
 * constraint DB -- lihat catatan lengkap di migrasi `create_locations_table`.
 *
 * Pemakaian oleh aset dibaca lewat {@see AssetUsageProvider} dengan id baris.
 * Aset hanya menempel pada Ruangan (database-schema.md §6: `location_id`
 * selalu Ruangan); pemakaian Lokasi Utama = aset di seluruh Ruangan di
 * bawahnya, dihitung provider lewat `locations.parent_id`.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string|null $parent_id
 * @property string $level
 * @property string $code
 * @property string $name
 * @property string|null $room_number
 * @property string|null $photo_path
 * @property string|null $qr_url
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Location|null $parent
 * @property-read Collection<int, Location> $rooms
 * @property-read Collection<int, LocationCharacteristic> $characteristics
 * @property-read Collection<int, LocationCharacteristicHistory> $characteristicHistories
 */
#[Fillable(['parent_id', 'code', 'name', 'photo_path', 'is_active'])]
class Location extends Model implements MasterRecord
{
    /** @use HasFactory<LocationFactory> */
    use BelongsToTenant, HasFactory, HasUuids, IsMasterData;

    protected $table = 'locations';

    public const LEVEL_UTAMA = 'utama';

    public const LEVEL_RUANGAN = 'ruangan';

    /**
     * Kode placeholder "Tidak Diketahui" (BR-159) -- satu-satunya kode yang
     * boleh berulang lintas tenant di level Utama, dan tidak boleh dipakai
     * lewat form tambah biasa (SCR-L15 error: "kode 99 dicadangkan untuk
     * placeholder").
     */
    public const CODE_UNKNOWN = '99';

    protected static function booted(): void
    {
        static::creating(function (Location $location): void {
            $location->level = $location->parent_id === null ? self::LEVEL_UTAMA : self::LEVEL_RUANGAN;

            if ($location->isRoom()) {
                $parent = self::query()->withoutGlobalScopes()->find($location->parent_id);

                if (! $parent instanceof self || ! $parent->isMainLocation()) {
                    throw LocationStructureException::parentMustBeMainLocation((string) $location->name);
                }

                $location->room_number = self::formatRoomNumber($location->tenant_id, $parent->code, (string) $location->code);

                // `qr_url` diisi sekali di sini (checkpoint 3.7, id UUID sudah
                // tersedia sebelum event `creating` -- lihat Model::performInsert())
                // memakai rute tetap `qr.rooms.show`, sama pola dengan `room_number`:
                // tidak berubah lagi walau data Ruangan lain diedit.
                $location->qr_url = route('qr.rooms.show', $location);
            }
        });

        static::updating(function (Location $location): void {
            if ($location->isDirty('parent_id')) {
                throw LocationStructureException::parentFixed((string) $location->name);
            }

            if ($location->isDirty('code') && $location->isRoom()) {
                $location->room_number = self::formatRoomNumber($location->tenant_id, (string) $location->parent?->code, (string) $location->code);
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'level' => 'string',
        ];
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'parent_id')->withTrashed();
    }

    /**
     * Ruangan di bawah Lokasi Utama ini yang belum dibuang.
     *
     * @return HasMany<Location, $this>
     */
    public function rooms(): HasMany
    {
        return $this->hasMany(Location::class, 'parent_id');
    }

    /**
     * Karakteristik Ruangan (SCR-E03/E05, checkpoint 3.7) -- hanya berarti
     * untuk baris level Ruangan (FR-03: Utama "tanpa karakteristik").
     *
     * @return HasMany<LocationCharacteristic, $this>
     */
    public function characteristics(): HasMany
    {
        return $this->hasMany(LocationCharacteristic::class, 'location_id');
    }

    /**
     * Riwayat perubahan Ruangan (SCR-E06, BR-22, checkpoint 3.7): karakteristik
     * dan penamaan, terurut terbaru dulu.
     *
     * @return HasMany<LocationCharacteristicHistory, $this>
     */
    public function characteristicHistories(): HasMany
    {
        return $this->hasMany(LocationCharacteristicHistory::class, 'location_id')->latest('created_at');
    }

    public function isMainLocation(): bool
    {
        return $this->level === self::LEVEL_UTAMA;
    }

    public function isRoom(): bool
    {
        return $this->level === self::LEVEL_RUANGAN;
    }

    public function isUnknownPlaceholder(): bool
    {
        return $this->code === self::CODE_UNKNOWN;
    }

    /**
     * Ruangan placeholder "Tidak Diketahui" (DD-44, BR-159, G-74): Ruangan
     * mana pun yang induknya Lokasi Utama berkode {@see self::CODE_UNKNOWN}.
     * Ruangan biasa yang kebetulan berkode 99 di bawah Lokasi Utama lain
     * BUKAN placeholder. Dipakai aturan pemindahan; {@see self::isUnknownPlaceholder()}
     * (hanya melihat kode baris sendiri) tetap untuk tampilan lama.
     */
    public function isUnknownPlaceholderRoom(): bool
    {
        return $this->isRoom() && $this->parent?->code === self::CODE_UNKNOWN;
    }

    /**
     * Saran kode sub-lokasi berikutnya di bawah satu Lokasi Utama --
     * kode dua digit berurutan pertama yang belum dipakai, mulai 01 (FR-03,
     * SCR-E04; keputusan pemilik 12 Desember 2026, issue #346, menggantikan
     * kelipatan sepuluh). Kode ruangan yang sudah dihapus lunak tetap dihitung
     * terpakai. Boleh diubah petugas; ini hanya nilai awal yang ditampilkan form.
     */
    public static function nextRoomCodeSuggestion(string $mainLocationId): string
    {
        $used = self::query()
            ->withoutGlobalScopes()
            ->where('parent_id', $mainLocationId)
            ->withTrashed()
            ->pluck('code')
            ->all();

        for ($code = 1; $code <= 98; $code++) {
            $formatted = str_pad((string) $code, 2, '0', STR_PAD_LEFT);

            if (! in_array($formatted, $used, true)) {
                return $formatted;
            }
        }

        return self::CODE_UNKNOWN;
    }

    private static function formatRoomNumber(string $tenantId, string $mainLocationCode, string $roomCode): string
    {
        $tenantCode = Tenant::query()->withTrashed()->whereKey($tenantId)->value('code');

        return "{$tenantCode}-{$mainLocationCode}-{$roomCode}";
    }

    /**
     * Lokasi Utama yang masih punya Ruangan tidak dapat dibuang (BR-09) --
     * sama pola {@see MasterCategory::isUsedByOtherMasters()}.
     */
    protected function isUsedByOtherMasters(): bool
    {
        return $this->isMainLocation() && $this->rooms()->exists();
    }
}
