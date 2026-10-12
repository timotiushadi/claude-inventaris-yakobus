<?php

namespace App\Models\Concerns;

use App\Exceptions\InterTenantTransferException;
use App\Models\Scopes\TransferLedgerSideScope;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Dipakai model Buku Perpindahan Antar Tenant yang menyangkut dua tenant: induk
 * (`inter_tenant_transfers`) dan langkahnya (kolom salinan), ADR-0012 butir 5.
 * Padanan {@see BelongsToTenant} untuk tabel dua sisi.
 *
 * Memasang {@see TransferLedgerSideScope} dan dua penjaga di event `creating`:
 * tenant asal harus berbeda dari tenant tujuan, dan tenant asal harus tenant aktif
 * (tenant tidak boleh menulis atas nama tenant lain). Kolom `from_tenant_id` yang
 * kosong diisi dari tenant aktif. Penjaga "asal = tenant aktif" dilewati hanya saat
 * `TenantContext::isBypassed()` (jalur yang sama dengan scope), tidak ada pengecualian
 * lain. Backfill (checkpoint 5.5a tahap 2) berjalan dengan tenant aktif = tenant asal,
 * jadi tidak butuh pengecualian.
 *
 * UTANG 5.6a/5.6b (S1): Terima Hibah (langkah `terbit_di_tujuan`) ditulis oleh tenant TUJUAN, padahal
 * penjaga `creating` di bawah menolak `from_tenant_id` selain tenant aktif. Penjaga ini HARUS
 * dirancang ulang secara tegas di 5.6b (mis. siapa yang boleh menulis langkah sisi tujuan); jangan
 * dilonggarkan diam-diam.
 *
 * @phpstan-require-extends Model
 */
trait InvolvesTwoTenants
{
    public static function bootInvolvesTwoTenants(): void
    {
        static::addGlobalScope(new TransferLedgerSideScope);

        static::creating(function (Model $model): void {
            $context = app(TenantContext::class);

            if ($model->getAttribute('from_tenant_id') === null && ! $context->isBypassed()) {
                $model->setAttribute('from_tenant_id', $context->id());
            }

            $from = $model->getAttribute('from_tenant_id');
            $to = $model->getAttribute('to_tenant_id');

            if ($from !== null && $from === $to) {
                throw InterTenantTransferException::sameTenant();
            }

            if (! $context->isBypassed() && $from !== $context->id()) {
                throw InterTenantTransferException::fromTenantIsNotActive();
            }
        });
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function fromTenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'from_tenant_id');
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function toTenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'to_tenant_id');
    }
}
