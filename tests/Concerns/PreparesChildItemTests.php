<?php

namespace Tests\Concerns;

use App\Models\Asset;
use App\Models\MasterStatus;
use App\Models\Role;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\MasterStatusSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TenantSeeder;

/**
 * Perkakas bersama test Item Anak Tipe A (checkpoint 4.5a): seed matriks
 * kewenangan sungguhan, dua tenant, aset di status tertentu, dan masuk sebagai
 * role di tenant tertentu.
 */
trait PreparesChildItemTests
{
    use BuildsTenantRoles;

    protected Tenant $tenant;

    protected Tenant $other;

    protected function seedChildItemWorld(): void
    {
        $this->seed([TenantSeeder::class, RoleSeeder::class, PermissionSeeder::class, RolePermissionSeeder::class, MasterStatusSeeder::class]);
        $this->tenant = Tenant::query()->where('code', 'SY')->firstOrFail();
        $this->other = Tenant::query()->where('code', 'JP')->firstOrFail();
    }

    protected function actingAsRole(string $roleCode, ?Tenant $tenant = null): static
    {
        $tenant ??= $this->tenant;
        $user = $this->userWithRole($tenant, Role::query()->where('code', $roleCode)->firstOrFail());

        return $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $tenant->id]);
    }

    protected function statusOf(string $code): MasterStatus
    {
        return MasterStatus::query()->where('code', $code)->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function asset(array $overrides = [], ?Tenant $tenant = null, string $statusCode = 'BAIK'): Asset
    {
        return Asset::factory()->create([
            'tenant_id' => ($tenant ?? $this->tenant)->id,
            'master_status_id' => $this->statusOf($statusCode)->id,
            ...$overrides,
        ]);
    }

    /**
     * Isian Tambah Item Anak yang sah (STNK tahunan, basis tenggat).
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function definition(array $overrides = []): array
    {
        return [
            'name' => 'STNK',
            'interval_type' => 'year',
            'interval_value' => 1,
            'interval_basis' => 'due',
            'due_date' => '2026-03-17',
            ...$overrides,
        ];
    }
}
