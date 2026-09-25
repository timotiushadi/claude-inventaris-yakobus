<?php

namespace Database\Factories;

use App\Models\AssetDraft;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Bawaan: draft kosong (`payload` berisi catatan saja) di tenant baru.
 *
 * @extends Factory<AssetDraft>
 */
class AssetDraftFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'master_item_id' => null,
            'payload' => ['name_note' => fake()->words(3, true)],
            'created_by' => User::factory(),
        ];
    }
}
