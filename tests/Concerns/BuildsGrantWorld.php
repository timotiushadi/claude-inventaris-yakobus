<?php

namespace Tests\Concerns;

use App\Enums\GrantBaStatus;
use App\Enums\InterTenantTransferStatus;
use App\Models\Asset;
use App\Models\InterTenantTransfer;
use App\Models\Tenant;

/**
 * Perkakas uji Hibah Antar Tenant (checkpoint 5.6a): menyusun catatan Buku jenis Hibah di
 * tahap mana pun TANPA penulis resmi, berpindah antar tenant aktif, dan menulis kolom
 * lewat `unlocking()` seperti penulis resmi. Pemakai wajib `RefreshDatabase`.
 */
trait BuildsGrantWorld
{
    use BuildsInterTenantWorld;

    /**
     * Jadikan `$tenant` tenant aktif (tanpa menyentuh session).
     */
    protected function actAs(Tenant $tenant): void
    {
        $this->context->set($tenant, remember: false);
    }

    /**
     * Catatan Hibah asal -> tujuan pada tahap `$status`, dibuat sebagai tenant asal; tenant aktif
     * kembali ke tenant asal sesudahnya. BA final dan aset tujuan diisi bila tahapnya
     * mensyaratkan.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function grantAt(InterTenantTransferStatus $status = InterTenantTransferStatus::Diajukan, array $attributes = []): InterTenantTransfer
    {
        $this->actAs($this->origin);

        $defaults = [
            'from_tenant_id' => $this->origin->id,
            'to_tenant_id' => $this->destination->id,
            'status' => $status,
        ];

        if ($status !== InterTenantTransferStatus::Diajukan && $status !== InterTenantTransferStatus::Dibatalkan) {
            $defaults += ['ba_status' => GrantBaStatus::Final, 'ba_number' => 'BA/001/2026', 'document_path' => 'grant-documents/ba.pdf'];
        }

        if ($status === InterTenantTransferStatus::Dibatalkan) {
            $defaults += ['cancel_reason' => 'Salah pilih aset'];
        }

        if ($status === InterTenantTransferStatus::Selesai) {
            $defaults += ['to_asset_id' => $this->assetOf($this->destination)->id, 'to_asset_number' => 'JP-I-2026-0001'];
        }

        return InterTenantTransfer::factory()->grant()->create([...$defaults, ...$attributes]);
    }

    /**
     * Aset baru milik `$tenant`; tenant aktif dipulihkan ke tenant aktif sebelumnya.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function assetOf(Tenant $tenant, array $attributes = []): Asset
    {
        $previous = $this->context->idOrNull();
        $this->actAs($tenant);

        try {
            return Asset::factory()->create(['tenant_id' => $tenant->id, ...$attributes]);
        } finally {
            if ($previous !== null) {
                $this->context->set($previous, remember: false);
            }
        }
    }

    /**
     * Tulis kolom seperti penulis resmi: dibuka lewat `unlocking()`, disimpan lewat model.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function writeColumns(InterTenantTransfer $transfer, array $attributes): void
    {
        InterTenantTransfer::unlocking(array_keys($attributes), function () use ($transfer, $attributes): void {
            $transfer->forceFill($attributes)->save();
        });
    }
}
