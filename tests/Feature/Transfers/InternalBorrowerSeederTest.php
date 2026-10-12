<?php

namespace Tests\Feature\Transfers;

use App\Models\Borrower;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\TenantMasterSeeder;
use Database\Seeders\TenantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * `TenantMasterSeeder` mengisi `internal_tenant_id` langsung untuk entri "Internal — Tenant {Kode}"
 * (BR-155, G-164, checkpoint 5.5a) dan tetap idempoten.
 */
class InternalBorrowerSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_internal_entry_points_to_its_tenant_and_the_seed_is_idempotent(): void
    {
        $this->seed([TenantSeeder::class, TenantMasterSeeder::class]);
        $this->seed(TenantMasterSeeder::class);

        $tenants = Tenant::query()->get()->keyBy('code');
        $rows = Borrower::withoutGlobalScopes()->orderBy('name')->get();

        $this->assertCount(6, $rows);

        foreach ($rows as $row) {
            $code = substr($row->name, strlen('Internal — Tenant '));
            $this->assertSame($tenants[$code]->id, $row->internal_tenant_id);
            $this->assertNotSame($row->tenant_id, $row->internal_tenant_id);
        }
    }

    public function test_a_renamed_internal_borrower_is_not_duplicated_by_a_reseed_but_a_discarded_one_is_replaced(): void
    {
        $this->seed([TenantSeeder::class, TenantMasterSeeder::class]);
        $sy = Tenant::query()->where('code', 'SY')->firstOrFail();
        $jp = Tenant::query()->where('code', 'JP')->firstOrFail();

        $renamed = Borrower::withoutGlobalScopes()->where('tenant_id', $sy->id)->where('internal_tenant_id', $jp->id)->sole();
        $renamed->update(['name' => 'Paroki Tetangga JP']);

        $this->seed(TenantMasterSeeder::class);

        $this->assertSame(1, Borrower::withoutGlobalScopes()->where('tenant_id', $sy->id)->where('internal_tenant_id', $jp->id)->count());
        $this->assertSame(6, Borrower::withoutGlobalScopes()->count());

        // Yang sudah dibuang tidak dihitung: seed membuat entri baru bernama bawaan.
        app(TenantContext::class)->set($sy, false);
        $renamed->delete();
        $this->seed(TenantMasterSeeder::class);

        $this->assertSame(1, Borrower::withoutGlobalScopes()->whereNull('deleted_at')->where('tenant_id', $sy->id)->where('internal_tenant_id', $jp->id)->count());
    }
}
