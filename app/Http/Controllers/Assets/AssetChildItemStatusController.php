<?php

namespace App\Http\Controllers\Assets;

use App\Exceptions\ChildItemException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Assets\ChangeChildItemStatusRequest;
use App\Models\Asset;
use App\Models\AssetChildItem;
use App\Models\MasterStatus;
use App\Policies\AssetPolicy;
use App\Support\Assets\ChildItems\ChildItemStatusChanger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

/**
 * Ubah Status Komponen, Item Anak Tipe B (FR-07, BR-63..BR-68), checkpoint
 * 4.5b. Hanya menambah riwayat: tidak ada rute ubah atau hapus baris riwayat
 * (BR-65, S-04). Wewenang lewat `can:manageChildItems,asset`
 * ({@see AssetPolicy}); seluruh penulisan lewat {@see ChildItemStatusChanger}.
 * Item aset lain atau tenant lain tidak ditemukan (404, `scopeBindings`).
 */
class AssetChildItemStatusController extends Controller
{
    public function store(ChangeChildItemStatusRequest $request, Asset $asset, AssetChildItem $childItem, ChildItemStatusChanger $changer): RedirectResponse
    {
        $target = MasterStatus::withTrashed()->findOrFail($request->string('status_id')->toString());

        try {
            $changer->changeManually(
                $childItem,
                $target,
                $request->user(),
                $request->validated('note'),
                $request->validated('expected_status_id'),
            );
        } catch (ChildItemException $exception) {
            // Pesan pengecualian hanya untuk log; layar memakai teks dari lang/.
            Log::info($exception->getMessage(), ['asset_id' => $asset->id, 'child_item_id' => $childItem->id, 'reason' => $exception->reason]);

            throw $exception->toValidationException();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('ui.child_item_b.flash.status_changed')]);

        return to_route('assets.show', $asset);
    }
}
