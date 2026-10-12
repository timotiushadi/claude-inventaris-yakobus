<?php

namespace Tests\Concerns;

use App\Models\Asset;
use App\Models\AssetLoan;
use App\Models\Borrower;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;

/**
 * Dunia uji Buku Perpindahan Antar Tenant: tiga tenant (asal SY, tujuan JP, ketiga AG)
 * dan perkakas menyusun aset, Peminjam Internal, dan peminjaman di tenant aktif.
 * Pemakai wajib `RefreshDatabase`.
 */
trait BuildsInterTenantWorld
{
    protected Tenant $origin;

    protected Tenant $destination;

    protected Tenant $outsider;

    protected TenantContext $context;

    protected function buildTenants(): void
    {
        $this->origin = Tenant::factory()->create(['code' => 'SY']);
        $this->destination = Tenant::factory()->create(['code' => 'JP']);
        $this->outsider = Tenant::factory()->create(['code' => 'AG']);
        $this->context = app(TenantContext::class);
        $this->context->set($this->origin);
    }

    /**
     * Peminjam "Internal" di tenant aktif yang menunjuk `$target` (bawaan: tenant tujuan).
     */
    protected function internalBorrower(?Tenant $target = null): Borrower
    {
        return Borrower::factory()->create([
            'tenant_id' => $this->context->id(),
            'internal_tenant_id' => ($target ?? $this->destination)->id,
        ]);
    }

    protected function plainBorrower(): Borrower
    {
        return Borrower::factory()->create(['tenant_id' => $this->context->id()]);
    }

    /**
     * Aset baru di tenant aktif.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function assetInActiveTenant(array $attributes = []): Asset
    {
        return Asset::factory()->create(['tenant_id' => $this->context->id(), ...$attributes]);
    }

    /**
     * Peminjaman terbuka (atau tertutup) di tenant aktif, TANPA lewat Recorder.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function loanFor(Asset $asset, Borrower $borrower, bool $returned = false, array $attributes = []): AssetLoan
    {
        $factory = AssetLoan::factory();

        if ($returned) {
            $factory = $factory->returned();
        }

        return $factory->create(['asset_id' => $asset->id, 'borrower_id' => $borrower->id, ...$attributes]);
    }
}
