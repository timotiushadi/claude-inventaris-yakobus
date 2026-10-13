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
 * (`inter_tenant_transfers`), langkahnya, dan potret nilai hibah (kolom salinan),
 * ADR-0012 butir 5. Padanan {@see BelongsToTenant} untuk tabel dua sisi.
 *
 * Memasang {@see TransferLedgerSideScope} dan penjaga di event `creating`: tenant asal
 * harus berbeda dari tenant tujuan, kolom `from_tenant_id` yang kosong diisi dari tenant
 * aktif, lalu model memutuskan sendiri siapa yang boleh membuatnya lewat
 * {@see self::assertCreatableBy()} (tenant tidak boleh menulis atas nama tenant lain).
 * Penjaga sisi dilewati hanya saat `TenantContext::isBypassed()` (jalur yang sama dengan
 * scope), tidak ada pengecualian lain. Backfill (checkpoint 5.5a tahap 2) berjalan dengan
 * tenant aktif = tenant asal, jadi tidak butuh pengecualian.
 *
 * Dirancang ulang di checkpoint 5.6a (utang S1 / G-166 butir 5, G-171): penjaga lama
 * "asal = tenant aktif" untuk semua tabel tidak cocok dengan Terima Hibah, yang menulis
 * langkah `terbit_di_tujuan` dan `selesai` sebagai tenant TUJUAN. Sekarang aturannya per
 * model: INDUK dan potret nilai hanya dibuat tenant asal; LANGKAH dibuat tenant sisi
 * pemilik langkahnya (`InterTenantTransferStatus::writerSide()`).
 *
 * @phpstan-require-extends Model
 */
trait InvolvesTwoTenants
{
    public static function bootInvolvesTwoTenants(): void
    {
        static::addGlobalScope(new TransferLedgerSideScope);

        static::creating(function (self $model): void {
            $context = app(TenantContext::class);

            if ($model->getAttribute('from_tenant_id') === null && ! $context->isBypassed()) {
                $model->setAttribute('from_tenant_id', $context->id());
            }

            $from = $model->getAttribute('from_tenant_id');
            $to = $model->getAttribute('to_tenant_id');

            if ($from !== null && $from === $to) {
                throw InterTenantTransferException::sameTenant();
            }

            if (! $context->isBypassed()) {
                $model->assertCreatableBy($context->id());
            }
        });
    }

    /**
     * Tolak pembuatan baris bila tenant aktif bukan tenant yang berwenang menulisnya.
     * Dipanggil hanya bila `TenantContext` tidak dilewati.
     *
     * @throws InterTenantTransferException
     */
    abstract protected function assertCreatableBy(string $activeTenantId): void;

    /**
     * Penjaga bawaan untuk model yang hanya dibuat tenant ASAL (induk dan potret nilai).
     *
     * @throws InterTenantTransferException
     */
    protected function assertCreatedByOriginTenant(string $activeTenantId): void
    {
        if ($this->getAttribute('from_tenant_id') !== $activeTenantId) {
            throw InterTenantTransferException::fromTenantIsNotActive();
        }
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
