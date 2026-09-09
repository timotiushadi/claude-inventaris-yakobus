<?php

namespace Tests\Feature\Tenancy;

use App\Exceptions\TenantContextMissingException;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\Models\TenantedRecord;
use Tests\TestCase;

/**
 * Test isolasi `docs/architecture/database-schema.md` §8 no. 1.
 *
 * ADR-0001 melepas jaminan isolasi tingkat infrastruktur; query scope menjadi
 * baris pertahanan tunggal. Yang dibuktikan di sini: query bertenant tanpa
 * tenant aktif berhenti, dan dengan tenant aktif tidak pernah menyeberang.
 */
class TenantScopeTest extends TestCase
{
    use RefreshDatabase;

    protected TenantContext $context;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('tenanted_records', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('label');
            $table->timestamps();
        });

        $this->context = app(TenantContext::class);
    }

    public function test_a_tenanted_query_without_an_active_tenant_throws(): void
    {
        $this->expectException(TenantContextMissingException::class);

        TenantedRecord::query()->get();
    }

    public function test_a_tenanted_query_never_returns_rows_of_another_tenant(): void
    {
        [$own, $other] = Tenant::factory()->count(2)->create()->all();

        $this->recordFor($own, 'milik sendiri');
        $this->recordFor($other, 'milik tenant lain');

        $this->context->set($own);

        $labels = TenantedRecord::query()->pluck('label');

        $this->assertSame(['milik sendiri'], $labels->all());
    }

    public function test_finding_a_row_of_another_tenant_by_key_returns_nothing(): void
    {
        [$own, $other] = Tenant::factory()->count(2)->create()->all();
        $foreign = $this->recordFor($other, 'milik tenant lain');

        $this->context->set($own);

        $this->assertNull(TenantedRecord::query()->find($foreign->id));
    }

    public function test_creating_a_row_fills_in_the_active_tenant(): void
    {
        $tenant = Tenant::factory()->create();
        $this->context->set($tenant);

        $record = TenantedRecord::query()->create(['label' => 'tanpa tenant_id eksplisit']);

        $this->assertSame($tenant->id, $record->tenant_id);
    }

    public function test_creating_a_row_without_an_active_tenant_throws(): void
    {
        $this->expectException(TenantContextMissingException::class);

        TenantedRecord::query()->create(['label' => 'tidak boleh lahir']);
    }

    public function test_reading_across_tenants_requires_run_without(): void
    {
        [$first, $second] = Tenant::factory()->count(2)->create()->all();

        $this->recordFor($first, 'satu');
        $this->recordFor($second, 'dua');

        $this->context->set($first);

        $all = $this->context->runWithout(fn () => TenantedRecord::query()->pluck('label'));

        $this->assertEqualsCanonicalizing(['satu', 'dua'], $all->all());
    }

    public function test_run_without_restores_the_scope_afterwards(): void
    {
        $tenant = Tenant::factory()->create();
        $this->context->set($tenant);

        $this->context->runWithout(fn () => TenantedRecord::query()->get());

        $this->assertFalse($this->context->isBypassed());

        $this->context->forget();

        $this->expectException(TenantContextMissingException::class);

        TenantedRecord::query()->get();
    }

    /**
     * Baris milik tenant tertentu, ditulis tanpa melewati scope.
     */
    protected function recordFor(Tenant $tenant, string $label): TenantedRecord
    {
        return $this->context->runWithout(
            fn () => TenantedRecord::query()->create([
                'tenant_id' => $tenant->id,
                'label' => $label,
            ]),
        );
    }
}
