<?php

namespace App\Models\Scopes;

use App\Exceptions\TenantContextMissingException;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Scope dua sisi Buku Perpindahan Antar Tenant (ADR-0012 butir 5, G-159): baris hanya
 * terlihat oleh tenant aktif yang menjadi `from_tenant_id` ATAU `to_tenant_id`-nya.
 *
 * SEKETAT {@see TenantScope}: tanpa tenant aktif melempar (bukan mengembalikan
 * seluruh baris), dan hanya `TenantContext::isBypassed()` yang melewatinya, persis
 * seperti `TenantScope`. Buku TIDAK dibaca lewat `TenantContext::runWithout()`;
 * tidak ada jalur baca lintas tenant. Kedua kolom dibaca dari baris itu sendiri
 * (langkah memakai kolom salinan), jadi tidak perlu gabung ke tabel lain.
 *
 * Kondisi OR dibungkus kurung (`where(fn => from OR to)`) supaya kondisi lain yang
 * ditambahkan kemudian (`where`, `orWhere` dari pemanggil, relasi) tidak pernah
 * membocorkan baris tenant ketiga.
 *
 * @implements Scope<Model>
 */
class TransferLedgerSideScope implements Scope
{
    /**
     * TenantContext diambil dari container di dalam apply() (alasan sama dengan
     * {@see TenantScope::apply()}): instance scope hidup statis, konteks per request.
     *
     * @param  Builder<covariant Model>  $builder
     */
    public function apply(Builder $builder, Model $model): void
    {
        $context = app(TenantContext::class);

        if ($context->isBypassed()) {
            return;
        }

        if (! $context->has()) {
            throw TenantContextMissingException::forQuery($model::class);
        }

        $tenantId = $context->id();

        $builder->where(function (Builder $sides) use ($model, $tenantId): void {
            $sides->where($model->qualifyColumn('from_tenant_id'), $tenantId)
                ->orWhere($model->qualifyColumn('to_tenant_id'), $tenantId);
        });
    }
}
