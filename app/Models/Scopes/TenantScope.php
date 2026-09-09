<?php

namespace App\Models\Scopes;

use App\Exceptions\TenantContextMissingException;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Mengikat setiap query pada tabel bertenant ke tenant aktif.
 *
 * ADR-0001 §Implikasi implementasi: "Setiap query Eloquent pada tabel bertenant
 * wajib melalui global scope yang mengikat ke `active_tenant_id` sesi; tidak ada
 * jalur query builder mentah yang melewati scope ini."
 *
 * Tanpa tenant aktif, scope melempar dan bukan mengembalikan seluruh baris.
 * Perilaku "aman saat gagal" ini yang diuji test isolasi
 * `docs/architecture/database-schema.md` §8 no. 1.
 *
 * @implements Scope<Model>
 */
class TenantScope implements Scope
{
    /**
     * TenantContext diambil dari container di dalam apply(), bukan lewat
     * constructor: instance scope dibuat sekali saat model di-boot dan bertahan
     * statis, sedangkan TenantContext hidup per request. Menyuntikkannya lebih
     * awal akan membekukan konteks request pertama pada server yang berumur
     * panjang.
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

        $builder->where($model->qualifyColumn('tenant_id'), $context->id());
    }
}
