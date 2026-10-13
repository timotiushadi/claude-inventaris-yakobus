<?php

namespace App\Http\Controllers\Assets;

use App\Enums\AcquisitionSource;
use App\Http\Controllers\Controller;
use App\Http\Requests\Assets\UpdateAssetRequest;
use App\Models\Asset;
use App\Models\Partner;
use App\Policies\AssetPolicy;
use App\Support\Assets\AssetDraftRules;
use App\Support\Assets\AssetEditOptions;
use App\Support\Assets\AssetEditor;
use App\Support\Assets\AssetEditRules;
use App\Support\Assets\StatusBadgePayload;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/**
 * SCR-C11 Edit Aset (`asset_edit`), checkpoint 4.4b. Wewenang lewat
 * `can:update,asset` ({@see AssetPolicy}); seluruh aturan dan penulisan ada di
 * {@see AssetEditRules} dan {@see AssetEditor}, controller hanya menyusun
 * props dan mengalihkan. Aset tenant lain tidak ditemukan (404, ADR-0001).
 * Tidak ada rute hapus aset. Simpan lewat POST karena berisi unggahan foto.
 *
 * Yang dikirim ke halaman: `asset` (nilai yang bisa diubah), `locked` (nomor
 * aset, kategori, ruangan, status -- hanya tampil), `readonly` (nilai, umur
 * ekonomis, kelompok pajak, nilai buku -- hanya tampil), `options`,
 * `restricted` beserta alasannya, dan `updated_at` yang dikirim balik form
 * untuk mendeteksi edit bersamaan.
 */
class AssetEditController extends Controller
{
    public function edit(Request $request, Asset $asset, AssetEditOptions $options): Response
    {
        $asset->load(['item.category.parent', 'category', 'location.parent', 'division', 'status', 'photos', 'customFieldValues']);
        $disk = Storage::disk('public');
        $restricted = $asset->status->isOwnedByProcess();
        $storedCustom = $asset->customFieldValues->pluck('value', 'category_custom_field_id');
        $subcategory = $asset->item->category;

        return Inertia::render('assets/edit', [
            'asset' => [
                'id' => $asset->id,
                'master_item_id' => $asset->master_item_id,
                'name_note' => $asset->name_note,
                'brand' => $asset->brand,
                'model_type' => $asset->model_type,
                'serial_number' => $asset->serial_number,
                'acquired_day' => $asset->acquired_day,
                'acquired_month' => $asset->acquired_month,
                'acquired_year' => $asset->acquired_year,
                'division_id' => $asset->division_id,
                'unit_type' => $asset->unit_type,
                'acquisition_source' => $asset->acquisition_source->value,
                'invoice_number' => $asset->invoice_number,
                'purchase_date' => $asset->purchase_date?->toDateString(),
                'mitra_id' => $asset->mitra_id,
                'donor_id' => $asset->donor_id,
                'requires_photo' => (bool) $subcategory->effectiveValues()['requires_photo']['value'],
                'imported_without_photo' => $asset->imported_without_photo,
                'custom_fields' => $subcategory->effectiveCustomFields()->map(fn (array $entry): array => [
                    'id' => $entry['field']->id,
                    'name' => $entry['field']->name,
                    'data_type' => $entry['field']->data_type->value,
                    'options' => $entry['field']->options ?? [],
                    'is_required' => $entry['field']->is_required,
                    'value' => $storedCustom->get($entry['field']->id),
                ])->values()->all(),
                'photos' => $asset->photos->map(fn ($photo): array => [
                    'id' => $photo->id,
                    'url' => $disk->url($photo->path),
                    'is_primary' => $photo->is_primary,
                ])->values()->all(),
            ],
            'locked' => [
                'asset_number' => $asset->asset_number,
                'category' => "{$asset->category->code} · {$asset->category->name}",
                'subcategory' => $subcategory->name,
                'room' => "{$asset->location->room_number} · {$asset->location->name}",
                'status' => $asset->status->name,
            ],
            // Badge Kanal 1 dihitung klien dari tiga penanda, bukan dari nama (BR-165).
            'status_badge' => StatusBadgePayload::for($asset->status),
            'readonly' => [
                'purchase_price' => $asset->purchase_price,
                'other_costs' => $asset->other_costs,
                'acquisition_value' => $asset->acquisition_value,
                'useful_life_years' => $asset->useful_life_years,
                'tax_group' => $asset->tax_group?->value,
                'book_value_accounting' => $asset->book_value_accounting,
                'book_value_tax' => $asset->book_value_tax,
            ],
            'options' => $options->for($asset),
            'subcategory_id' => $subcategory->id,
            'restricted' => $restricted,
            // Aset hasil Terima Hibah (5.6b): sumber dan tanggal perolehan terkunci; nomor asal hanya penjelasan.
            'grant_locked' => $asset->acquisition_source === AcquisitionSource::HibahAntarTenant,
            'origin_asset_number' => $asset->origin_asset_number,
            'restricted_reason' => $restricted ? __('validation.custom.asset.restricted_by_status', ['status' => $asset->status->name]) : null,
            'restricted_fields' => $restricted ? AssetEditRules::RESTRICTED_FIELDS : [],
            'updated_at' => $asset->updated_at?->toIso8601String(),
            'today' => now()->toDateString(),
            'maxPhotos' => AssetDraftRules::MAX_PHOTOS,
            'canAddItemType' => Gate::forUser($request->user())->allows('master.item-type.create'),
            'canAddPartner' => Gate::forUser($request->user())->allows('manage', Partner::class),
        ]);
    }

    public function update(UpdateAssetRequest $request, Asset $asset, AssetEditor $editor): RedirectResponse
    {
        $editor->update($asset, $request->validated(), (array) $request->file('photos', []), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('ui.asset_edit.flash.saved')]);

        return to_route('assets.show', $asset);
    }
}
