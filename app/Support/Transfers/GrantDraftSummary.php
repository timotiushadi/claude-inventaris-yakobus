<?php

namespace App\Support\Transfers;

use App\Exceptions\GiftValuationException;
use App\Models\AssetDraft;
use App\Models\Tenant;

/**
 * Ringkasan baca-saja draft penerima hibah untuk wizard Input Tunggal (SCR-C04) dan Konfirmasi Finalisasi
 * (SCR-C09), checkpoint 5.6b (B4). DAFTAR PUTIH LITERAL: hanya yang boleh dilihat tenant tujuan dari Buku dan
 * potret nilai (BR-145) -- nomor perpindahan, nomor aset ASAL, uraian asal, kode tenant asal, serta pratinjau
 * nilai dari {@see GiftValuationResolver} (lewat {@see InterTenantGrantReceiver::previewValuation()};
 * layar tidak menulis rumus, G-97). Tanpa id Buku, ruangan asal, BA, pelaku, maupun id aset asal.
 *
 * Potret/konfigurasi yang tidak dapat dihitung TIDAK meruntuhkan halaman: `valuation` null dan
 * `valuation_error` true; finalisasi yang menolak (galat tercatat), bukan layar ini.
 */
class GrantDraftSummary
{
    public function __construct(protected InterTenantGrantReceiver $receiver) {}

    /**
     * @return array{transfer_number: string, origin_asset_number: string, origin_item_description: string, origin_tenant_code: string, valuation: array{policy: string, purchase_price: string|null, other_costs: string|null, acquisition_value: string|null, acquired_date: string|null, useful_life_years: int|null, tax_group: string|null, book_value_accounting: string|null, book_value_tax: string|null}|null, valuation_error: bool}|null
     */
    public function for(AssetDraft $draft): ?array
    {
        if (! $draft->isGrant()) {
            return null;
        }

        $transfer = $draft->grantTransfer;

        if ($transfer === null) {
            return null;
        }

        try {
            $value = $this->receiver->previewValuation($transfer);
        } catch (GiftValuationException) {
            $value = null;
        }

        $acquired = $value === null || $value->acquiredYear === null || $value->acquiredMonth === null || $value->acquiredDay === null
            ? null
            : sprintf('%04d-%02d-%02d', $value->acquiredYear, $value->acquiredMonth, $value->acquiredDay);

        return [
            'transfer_number' => $transfer->transfer_number,
            'origin_asset_number' => $transfer->from_asset_number,
            'origin_item_description' => $transfer->item_description,
            'origin_tenant_code' => (string) Tenant::query()->withTrashed()->whereKey($transfer->from_tenant_id)->value('code'),
            'valuation' => $value === null ? null : [
                'policy' => $value->policy->value,
                'purchase_price' => $value->purchasePrice,
                'other_costs' => $value->otherCosts,
                'acquisition_value' => $value->acquisitionValue,
                'acquired_date' => $acquired,
                'useful_life_years' => $value->usefulLifeYears,
                'tax_group' => $value->taxGroup?->value,
                'book_value_accounting' => $value->bookValueAccounting,
                'book_value_tax' => $value->bookValueTax,
            ],
            'valuation_error' => $value === null,
        ];
    }
}
