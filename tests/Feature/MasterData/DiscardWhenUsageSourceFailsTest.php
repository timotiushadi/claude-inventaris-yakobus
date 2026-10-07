<?php

namespace Tests\Feature\MasterData;

use App\Contracts\MasterData\AssetUsageProvider;
use App\Exceptions\AssetUsageDataSourceException;
use App\Models\MasterUnit;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\MasterUnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenantRoles;
use Tests\TestCase;

/**
 * Mode gagal pemakaian master (checkpoint 4.5c, BR-09): bila provider tidak
 * dapat menjawab "apakah baris ini dipakai", pembuangan harus gagal tertutup
 * -- tidak ada baris yang terbuang diam-diam, termasuk pada buang massal.
 */
class DiscardWhenUsageSourceFailsTest extends TestCase
{
    use BuildsTenantRoles, RefreshDatabase;

    private Tenant $tenant;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterUnitSeeder::class);
        $this->tenant = Tenant::factory()->create(['code' => 'SY']);
        $this->admin = $this->userWithRole($this->tenant, $this->roleWith('admin', ['master.other.manage']));

        $this->app->instance(AssetUsageProvider::class, new class implements AssetUsageProvider
        {
            public function countInActiveTenant(string $masterTable, string $recordId): int
            {
                throw AssetUsageDataSourceException::forMissingValue();
            }

            public function countsInActiveTenant(string $masterTable): array
            {
                throw AssetUsageDataSourceException::forMissingValue();
            }

            public function isUsedInAnyTenant(string $masterTable, string $recordId): bool
            {
                throw AssetUsageDataSourceException::forMissingValue();
            }
        });
    }

    public function test_discarding_one_row_fails_and_keeps_the_row_when_the_provider_throws(): void
    {
        $unit = MasterUnit::factory()->create();

        $this->as($this->admin)->delete(route('master-data.units.destroy'), ['ids' => [$unit->id]])
            ->assertServerError();

        $this->assertNull(MasterUnit::withTrashed()->find($unit->id)?->deleted_at);
    }

    public function test_bulk_discard_rolls_back_every_row_when_the_provider_throws(): void
    {
        $units = MasterUnit::factory()->count(3)->create();

        $this->as($this->admin)->delete(route('master-data.units.destroy'), ['ids' => $units->modelKeys()])
            ->assertServerError();

        foreach ($units as $unit) {
            $this->assertNull(MasterUnit::withTrashed()->find($unit->id)?->deleted_at);
        }
    }

    /**
     * Masuk sebagai pengguna dengan tenant aktif di session.
     */
    private function as(User $user): self
    {
        return $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->tenant->id]);
    }
}
