<?php

namespace App\Models\Concerns;

use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Dipakai model yang datanya dimiliki satu tenant: aset, transaksi, PO, audit.
 *
 * Bukan untuk tabel data induk bersama (master kategori, master status, mitra,
 * donatur) yang sengaja tidak punya `tenant_id` (ADR-0001 §Decision), dan bukan
 * untuk tabel kewenangan `user_tenant_roles` / `user_tenant_role_events`:
 * keduanya justru harus terbaca lintas tenant, karena daftar tenant di layar
 * pemilihan tenant lahir dari sana. Memasang scope di situ akan membuat
 * pemilihan tenant mematikan dirinya sendiri.
 *
 * @phpstan-require-extends Model
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        // tenant_id diisi dari tenant aktif, bukan diminta dari pemanggil:
        // satu tempat pengisian berarti tidak ada jalur create yang lupa.
        // Bila konteks kosong, id() melempar — baris tanpa tenant tidak boleh
        // lahir sama sekali (ADR-0001).
        static::creating(function (Model $model): void {
            if ($model->getAttribute('tenant_id') === null) {
                $model->setAttribute('tenant_id', app(TenantContext::class)->id());
            }
        });
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
