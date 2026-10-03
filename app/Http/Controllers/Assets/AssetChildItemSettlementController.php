<?php

namespace App\Http\Controllers\Assets;

use App\Exceptions\ChildItemException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Assets\PreviewChildItemSettlementRequest;
use App\Http\Requests\Assets\SettleChildItemRequest;
use App\Models\Asset;
use App\Models\AssetChildItem;
use App\Policies\AssetPolicy;
use App\Support\Assets\ChildItems\ChildItemSettler;
use App\Support\Assets\FiscalCalendar;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

/**
 * Tuntaskan satu periode Item Anak Tipe A (BR-34, BR-35, BR-65), checkpoint
 * 4.5a. Hanya menambah riwayat penuntasan: tidak ada rute ubah atau hapus
 * baris riwayat (S-04). Wewenang lewat `can:manageChildItems,asset`
 * ({@see AssetPolicy}); seluruh penulisan lewat {@see ChildItemSettler}.
 */
class AssetChildItemSettlementController extends Controller
{
    /**
     * Pratinjau baca-saja "Tenggat Berikutnya" untuk dialog Tuntaskan. Tidak
     * menulis apa pun; rumusnya {@see ChildItemSettler::nextDueFor()}, sama
     * dengan penuntasan. Penolakan domain menjadi 422, bukan 500.
     */
    public function preview(PreviewChildItemSettlementRequest $request, Asset $asset, AssetChildItem $childItem, ChildItemSettler $settler): JsonResponse
    {
        try {
            $result = $settler->preview($childItem, FiscalCalendar::parseDate((string) $request->validated('paid_date')));
        } catch (ChildItemException $exception) {
            Log::info($exception->getMessage(), ['asset_id' => $asset->id, 'child_item_id' => $childItem->id, 'reason' => $exception->reason]);

            throw $exception->toValidationException();
        }

        return response()->json($result);
    }

    public function store(SettleChildItemRequest $request, Asset $asset, AssetChildItem $childItem, ChildItemSettler $settler): RedirectResponse
    {
        // Peringatan lunak (D-2), pola `confirm_name` Jenis Barang: pengiriman pertama tidak
        // menulis apa pun dan mengirim kembali peringatan terstruktur lewat flash
        // `child_item_warning`; form mengirim ulang dengan `confirm_paid_date` berisi tanggal
        // bayar yang sama sebagai tanda "Tetap simpan". Mengubah tanggal membatalkan konfirmasi.
        $paid = (string) $request->validated('paid_date');
        $warning = $settler->warningFor($childItem, $paid);

        if ($warning !== null && $request->validated('confirm_paid_date') !== $paid) {
            Inertia::flash('child_item_warning', $warning);

            return to_route('assets.show', $asset);
        }

        try {
            $settler->settle($childItem, $request->validated(), $request->user());
        } catch (ChildItemException $exception) {
            Log::info($exception->getMessage(), ['asset_id' => $asset->id, 'child_item_id' => $childItem->id, 'reason' => $exception->reason]);

            throw $exception->toValidationException();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('ui.child_item.flash.settled')]);

        return to_route('assets.show', $asset);
    }
}
