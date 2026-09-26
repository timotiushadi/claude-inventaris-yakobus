<?php

namespace App\Support\Assets;

use App\Enums\TaxGroup;
use App\Models\Asset;
use App\Models\AssetCustomFieldValue;
use App\Models\AssetDraft;
use App\Models\AssetPhoto;
use App\Models\MasterItem;
use App\Models\MasterStatus;
use App\Support\Invoice\InvoiceFiles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Finalisasi draft menjadi aset bernomor (SCR-C09, FR-05 tahap 8, BR-109,
 * BR-171), checkpoint 4.2a.
 *
 * Dalam satu transaksi: nomor aset terbit lewat {@see AssetNumberIssuer}
 * (penguncian baris ikut bertahan sampai transaksi selesai), baris aset dibuat
 * dengan status awal Baik, nilai Custom Field dan foto dipindah, lalu draft
 * dihapus. Bila salah satu langkah gagal, seluruhnya batal dan penghitung
 * ikut mundur -- tidak ada nomor kosong karena galat teknis. File foto baru
 * dipindah sesudah transaksi commit, supaya kegagalan database tidak
 * meninggalkan file yang sudah berpindah.
 *
 * Nilai buku sementara sama dengan nilai perolehan; penghitungnya lahir di
 * Fase 8 (batas cakupan Fase 4 butir 2).
 */
class AssetFinalizer
{
    public const INITIAL_STATUS_CODE = 'BAIK';

    public function __construct(
        protected AssetDraftRules $rules,
        protected AssetNumberIssuer $issuer,
        protected InvoiceFiles $invoiceFiles,
    ) {}

    /**
     * @throws ValidationException bila draft belum lengkap
     */
    public function finalize(AssetDraft $draft, string $userId): Asset
    {
        $payload = $draft->payload;
        $this->rules->finalize($payload)->validate();

        /** @var MasterItem $item */
        $item = $this->rules->activeItem($payload['master_item_id']);
        $subcategory = $item->category;
        $parent = $subcategory->parent;
        $effective = $subcategory->effectiveValues();

        $price = $this->cents($payload['purchase_price'] ?? null);
        $otherCosts = $this->cents($payload['other_costs'] ?? null);
        $acquisitionValue = $price === null ? null : $this->decimal($price + ($otherCosts ?? 0));

        $defaultLife = $effective['default_useful_life_years']['value'];
        $defaultTax = $effective['default_tax_group']['value'];
        $life = (int) $payload['useful_life_years'];
        $tax = TaxGroup::from((string) $payload['tax_group']);
        $isPurchase = $payload['acquisition_source'] === Asset::ACQUISITION_PEMBELIAN;

        $moves = [];

        $asset = DB::transaction(function () use ($draft, $payload, $item, $parent, $price, $otherCosts, $acquisitionValue, $life, $tax, $defaultLife, $defaultTax, $isPurchase, $userId, &$moves): Asset {
            $asset = Asset::query()->create([
                'asset_number' => $this->issuer->issue($parent, (int) $payload['acquired_year']),
                'master_item_id' => $item->id,
                'master_category_id' => $parent->id,
                'name_note' => $payload['name_note'] ?? null,
                'brand' => $payload['brand'] ?? null,
                'model_type' => $payload['model_type'] ?? null,
                'serial_number' => $payload['serial_number'] ?? null,
                'location_id' => $payload['location_id'],
                'division_id' => $payload['division_id'],
                'master_status_id' => MasterStatus::query()->where('code', self::INITIAL_STATUS_CODE)->valueOrFail('id'),
                'is_on_loan' => false,
                'unit_type' => $payload['unit_type'],
                'acquired_day' => (int) $payload['acquired_day'],
                'acquired_month' => (int) $payload['acquired_month'],
                'acquired_year' => (int) $payload['acquired_year'],
                'purchase_price' => $price === null ? null : $this->decimal($price),
                'other_costs' => $otherCosts === null ? null : $this->decimal($otherCosts),
                'acquisition_value' => $acquisitionValue,
                'book_value_accounting' => $acquisitionValue,
                'book_value_tax' => $acquisitionValue,
                'useful_life_years' => $life,
                'tax_group' => $tax,
                'useful_life_source' => $life === $defaultLife ? Asset::SOURCE_DEFAULT_KATEGORI : Asset::SOURCE_OVERRIDE_MANUAL,
                'tax_group_source' => $tax === $defaultTax ? Asset::SOURCE_DEFAULT_KATEGORI : Asset::SOURCE_OVERRIDE_MANUAL,
                'acquisition_source' => $payload['acquisition_source'],
                'invoice_number' => $isPurchase ? $payload['invoice_number'] : null,
                'purchase_date' => $isPurchase ? $payload['purchase_date'] : null,
                'mitra_id' => $isPurchase ? $payload['mitra_id'] : null,
                'donor_id' => $isPurchase ? null : ($payload['donor_id'] ?? null),
                'created_by' => $userId,
                'updated_by' => $userId,
            ]);

            foreach ($item->category->effectiveCustomFields() as $entry) {
                $value = $payload['custom_fields'][$entry['field']->id] ?? null;

                if ($value === null || $value === '') {
                    continue;
                }

                AssetCustomFieldValue::query()->create([
                    'asset_id' => $asset->id,
                    'category_custom_field_id' => $entry['field']->id,
                    'value' => (string) $value,
                ]);
            }

            foreach ($payload['photos'] ?? [] as $photo) {
                $target = 'assets/'.$asset->id.'/'.basename($photo['path']);
                $moves[$photo['path']] = $target;

                AssetPhoto::query()->create([
                    'asset_id' => $asset->id,
                    'path' => $target,
                    'is_primary' => (bool) $photo['is_primary'],
                ]);
            }

            $sourceInvoice = $payload['invoice_path'] ?? null;

            if (is_string($sourceInvoice) && $sourceInvoice !== '' && $this->invoiceFiles->existsForTenant($sourceInvoice, $asset->tenant_id)) {
                $copy = $this->invoiceFiles->copyForAsset($sourceInvoice, $asset->id, $asset->tenant_id);
                $asset->update(['invoice_path' => $copy]);
            }

            $draft->delete();

            return $asset;
        });

        $disk = Storage::disk('public');

        foreach ($moves as $from => $to) {
            $disk->move($from, $to);
        }

        $disk->deleteDirectory('asset-drafts/'.$draft->id);
        $this->invoiceFiles->releaseIfUnused($payload['invoice_path'] ?? null);

        return $asset;
    }

    /**
     * Nilai uang dalam sen, supaya penjumlahan tidak memakai bilangan pecahan
     * (DD-18: uang tidak pernah FLOAT).
     */
    protected function cents(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        [$whole, $fraction] = array_pad(explode('.', (string) $value, 2), 2, '');

        return ((int) $whole) * 100 + (int) str_pad(substr($fraction, 0, 2), 2, '0');
    }

    protected function decimal(int $cents): string
    {
        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
