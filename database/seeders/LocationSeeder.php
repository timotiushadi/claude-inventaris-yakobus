<?php

namespace Database\Seeders;

use App\Models\Location;
use App\Models\Tenant;
use Illuminate\Database\Seeder;

/**
 * Seed Lokasi Utama (FR-03, BR-162) + placeholder "Tidak Diketahui" (BR-159,
 * checkpoint 3.6). Kode final per `docs/prd/01-master-data-kategori-lokasi.md`
 * FR-03 -- bukan usulan seperti {@see TenantMasterSeeder}.
 *
 * Setiap tenant hanya mendapat baris kode miliknya sendiri, plus satu baris
 * kode 99 + satu Ruangan placeholder di bawahnya (BR-159: placeholder
 * "Tidak Diketahui" per tenant, dua tingkat). Ruangan lain tidak di-seed --
 * dibuat Admin lewat SCR-E04. Tidak menimpa baris yang sudah ada, supaya
 * seed ulang tidak menggandakan atau menghidupkan lagi baris yang dibuang.
 * Harus berjalan sesudah {@see TenantSeeder}.
 */
class LocationSeeder extends Seeder
{
    /**
     * Kode Lokasi Utama per kode tenant (FR-03). Kunci ditulis sebagai
     * angka murni jadi PHP otomatis mengubahnya jadi integer array key --
     * dikembalikan ke string dua digit lewat {@see self::codesFor()},
     * bukan menambah tanda baca semu hanya supaya tetap string. "99"
     * ditambahkan ke ketiganya secara terpisah di {@see self::run()}.
     *
     * @var array<string, array<int, string>>
     */
    private const MAIN_LOCATIONS = [
        'SY' => [10 => 'Sekretariat', 20 => 'Balai Paroki', 30 => 'Gereja', 40 => 'Pastoran', 50 => 'Outdoor'],
        'AG' => [60 => 'Menganti'],
        'JP' => [70 => 'Kapel John Paul II'],
    ];

    private const UNKNOWN_NAME = 'Tidak Diketahui';

    public function run(): void
    {
        $tenants = Tenant::query()->orderBy('code')->get();

        foreach ($tenants as $tenant) {
            foreach ($this->codesFor($tenant->code) as $code => $name) {
                $this->seedMainLocation($tenant, $code, $name);
            }

            $unknown = $this->seedMainLocation($tenant, Location::CODE_UNKNOWN, self::UNKNOWN_NAME);
            $this->seedRoom($tenant, $unknown, Location::CODE_UNKNOWN, self::UNKNOWN_NAME);
        }
    }

    /**
     * @return array<string, string>
     */
    private function codesFor(string $tenantCode): array
    {
        $codes = [];

        foreach (self::MAIN_LOCATIONS[$tenantCode] ?? [] as $code => $name) {
            $codes[str_pad((string) $code, 2, '0', STR_PAD_LEFT)] = $name;
        }

        return $codes;
    }

    private function seedMainLocation(Tenant $tenant, string $code, string $name): Location
    {
        $existing = Location::query()->withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('level', Location::LEVEL_UTAMA)
            ->where('code', $code)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $location = new Location;
        $location->forceFill(['tenant_id' => $tenant->id, 'code' => $code, 'name' => $name, 'is_active' => true])->save();

        return $location;
    }

    private function seedRoom(Tenant $tenant, Location $mainLocation, string $code, string $name): void
    {
        $exists = Location::query()->withoutGlobalScopes()
            ->where('parent_id', $mainLocation->id)
            ->where('code', $code)
            ->exists();

        if ($exists) {
            return;
        }

        // `room_number` dihitung otomatis di event `creating` model
        // ({@see Location::booted()}), tidak perlu diisi manual di sini.
        $room = new Location;
        $room->forceFill([
            'tenant_id' => $tenant->id,
            'parent_id' => $mainLocation->id,
            'code' => $code,
            'name' => $name,
            'is_active' => true,
        ])->save();
    }
}
