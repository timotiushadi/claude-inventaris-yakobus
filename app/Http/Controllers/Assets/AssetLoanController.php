<?php

namespace App\Http\Controllers\Assets;

use App\Http\Controllers\Controller;
use App\Http\Requests\Assets\StoreAssetLoanRequest;
use App\Models\Asset;
use App\Policies\AssetPolicy;
use App\Support\Assets\AssetLoanRecorder;
use App\Support\Concurrency\ConcurrencyFailure;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * SCR-F04 Peminjaman Aset (checkpoint 5.4a, BR-131, BR-148). Hanya menambah baris
 * peminjaman: tidak ada rute ubah atau hapus (BR-20, S-04). Wewenang lewat
 * `can:recordLoan,asset` ({@see AssetPolicy}); seluruh penulisan lewat
 * {@see AssetLoanRecorder}.
 *
 * Penolakan bisnis dilempar sebagai `AssetLoanException` yang merender dirinya
 * sendiri (409/toast untuk konflik, galat validasi untuk larangan dan isian salah)
 * dan dicatat satu baris INFO lewat `report()`. Hanya kegagalan proses basis data
 * (deadlock, batas tunggu kunci; siklus kunci bersama sepola G-134 butir 9) ditangkap
 * lewat {@see ConcurrencyFailure}: toast "coba lagi", 303, satu WARNING.
 */
class AssetLoanController extends Controller
{
    public function store(StoreAssetLoanRequest $request, Asset $asset, AssetLoanRecorder $recorder): RedirectResponse
    {
        $written = ConcurrencyFailure::attempt(
            'asset_loan.record',
            ['asset_id' => $asset->id],
            fn () => $recorder->record(
                $asset,
                $request->string('borrower_id')->toString(),
                $request->string('loan_date')->toString(),
                $request->string('planned_return_date')->toString(),
                $request->filled('note') ? $request->string('note')->toString() : null,
                $request->user(),
            ),
        );

        if (! $written) {
            // Korban deadlock / batas tunggu kunci: InnoDB sudah membatalkan seluruh transaksi.
            Inertia::flash('toast', ['type' => 'error', 'message' => __('ui.asset_loan.flash.concurrency_retry')]);

            return back(303, fallback: route('assets.show', $asset));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('ui.asset_loan.flash.recorded')]);

        return to_route('assets.show', $asset);
    }
}
