<?php

namespace Database\Factories;

use App\Models\Tenant;
use Database\Seeders\TenantSeeder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Tenant>
 */
class TenantFactory extends Factory
{
    /**
     * Kode tenant sungguhan dari {@see TenantSeeder}.
     * Kode acak tidak boleh sama dengan salah satunya: tenant itu punya
     * berkas fixture sendiri (ADR-0004) dan sering dibuat eksplisit di test,
     * jadi tabrakan membuat test gagal sesekali secara acak.
     *
     * @var list<string>
     */
    private const RESERVED_CODES = ['SY', 'JP', 'AG'];

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => $this->randomFreeCode(),
            'name' => 'Paroki '.fake()->city(),
            'type' => 'paroki',
            'color_token' => 'tenant-primary',
            'is_active' => true,
        ];
    }

    /**
     * Kode acak dua huruf yang unik dan bukan kode tenant sungguhan.
     */
    private function randomFreeCode(): string
    {
        do {
            $code = Str::upper(fake()->unique()->lexify('??'));
        } while (in_array($code, self::RESERVED_CODES, true));

        return $code;
    }

    /**
     * Tenant berjenis kapel.
     */
    public function kapel(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => 'kapel',
            'name' => 'Kapel '.fake()->city(),
        ]);
    }

    /**
     * Tenant berjenis stasi.
     */
    public function stasi(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => 'stasi',
            'name' => 'Stasi '.fake()->city(),
        ]);
    }

    /**
     * Tenant yang dinonaktifkan.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }
}
