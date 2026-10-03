<?php

namespace App\Http\Controllers\Assets;

use App\Exceptions\ChildItemException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Assets\StoreChildItemRequest;
use App\Http\Requests\Assets\UpdateChildItemRequest;
use App\Models\Asset;
use App\Models\AssetChildItem;
use App\Policies\AssetPolicy;
use App\Support\Assets\ChildItems\ChildItemEditor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

/**
 * Tambah dan ubah Item Anak Tipe A (FR-07, BR-30, BR-31), checkpoint 4.5a.
 * Wewenang lewat `can:manageChildItems,asset` ({@see AssetPolicy}); seluruh
 * penulisan lewat {@see ChildItemEditor}. Tidak ada rute hapus (BR-65:
 * nonaktifkan lewat `is_active`). Item aset lain atau tenant lain tidak
 * ditemukan (404, `scopeBindings`, ADR-0001). Layar baca ada di Detail Aset.
 */
class AssetChildItemController extends Controller
{
    public function store(StoreChildItemRequest $request, Asset $asset, ChildItemEditor $editor): RedirectResponse
    {
        try {
            $editor->create($asset, $request->validated(), $request->user());
        } catch (ChildItemException $exception) {
            Log::info($exception->getMessage(), ['asset_id' => $asset->id, 'reason' => $exception->reason]);

            throw $exception->toValidationException();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('ui.child_item.flash.created')]);

        return to_route('assets.show', $asset);
    }

    public function update(UpdateChildItemRequest $request, Asset $asset, AssetChildItem $childItem, ChildItemEditor $editor): RedirectResponse
    {
        try {
            $editor->update($childItem, $request->validated(), $request->user());
        } catch (ChildItemException $exception) {
            Log::info($exception->getMessage(), ['asset_id' => $asset->id, 'child_item_id' => $childItem->id, 'reason' => $exception->reason]);

            throw $exception->toValidationException();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('ui.child_item.flash.updated')]);

        return to_route('assets.show', $asset);
    }
}
