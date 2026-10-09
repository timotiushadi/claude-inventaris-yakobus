<?php

namespace Database\Factories;

use App\Enums\TaxGroup;
use App\Models\MasterCategory;
use App\Models\MasterUnit;
use Illuminate\Database\Eloquent\Factories\Factory;
use RuntimeException;

/**
 * Bawaan: Kategori Induk lengkap. {@see sub()} membuat Sub-kategori yang
 * mewarisi seluruh nilai induknya.
 *
 * @extends Factory<MasterCategory>
 */
class MasterCategoryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'parent_id' => null,
            // Closure: Sub-kategori menimpa kode jadi null, sehingga kode tidak terpakai sia-sia.
            'code' => fn (): string => $this->freeParentCode(),
            'name' => fake()->unique()->words(2, true),
            'master_unit_id' => MasterUnit::factory(),
            'requires_photo' => false,
            'default_useful_life_years' => 5,
            'default_tax_group' => TaxGroup::I,
            'tax_group_reviewed' => false,
            'needs_maintenance_schedule' => false,
            'is_active' => true,
        ];
    }

    /**
     * Kode Kategori Induk acak (010-990, kelipatan 10, BR-03) yang belum dipakai
     * baris mana pun, termasuk baris yang sudah dibuang: kolom `code` UNIQUE dan
     * seeder sudah mengisi 010-140, jadi kode yang sepenuhnya acak kadang
     * menabrak dan membuat test gagal secara acak.
     */
    private function freeParentCode(): string
    {
        $taken = MasterCategory::withTrashed()->whereNotNull('code')->pluck('code')->all();

        $free = [];
        for ($tens = 1; $tens <= 99; $tens++) {
            $code = str_pad((string) ($tens * 10), 3, '0', STR_PAD_LEFT);
            if (! in_array($code, $taken, true)) {
                $free[] = $code;
            }
        }

        if ($free === []) {
            throw new RuntimeException('Seluruh kode Kategori Induk 010-990 sudah terpakai.');
        }

        return fake()->unique()->randomElement($free);
    }

    public function sub(MasterCategory $parent): static
    {
        return $this->state(fn (): array => [
            'parent_id' => $parent->id,
            'code' => null,
            'master_unit_id' => null,
            'requires_photo' => null,
            'default_useful_life_years' => null,
            'default_tax_group' => null,
            'needs_maintenance_schedule' => null,
        ]);
    }
}
