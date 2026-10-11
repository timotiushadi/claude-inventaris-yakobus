<?php

namespace App\Http\Controllers\Assets;

use App\Http\Controllers\Controller;
use App\Http\Requests\Assets\ReturnAssetLoanRequest;
use App\Models\Asset;
use App\Models\AssetLoan;
use App\Policies\AssetPolicy;
use App\Support\Assets\AssetLoanReturner;
use App\Support\Concurrency\ConcurrencyFailure;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * SCR-F05/F06 Pengembalian Aset (checkpoint 5.4a, BR-133). Mengisi kolom
 * pengembalian sekali; tidak ada rute ubah atau hapus (BR-20, S-04). Wewenang lewat
 * `can:recordLoan,asset` ({@see AssetPolicy}); `scopeBindings()` memastikan
 * peminjaman milik aset di URL (milik aset lain = 404); seluruh penulisan lewat
 * {@see AssetLoanReturner}. Pengembalian selalu boleh (G-86).
 *
 * Penolakan bisnis dirender `AssetLoanException` sendiri; hanya kegagalan proses
 * basis data (deadlock, batas tunggu kunci) ditangkap lewat {@see ConcurrencyFailure}.
 */
class AssetLoanReturnController extends Controller
{
    public function store(ReturnAssetLoanRequest $request, Asset $asset, AssetLoan $loan, AssetLoanReturner $returner): RedirectResponse
    {
        $written = ConcurrencyFailure::attempt(
            'asset_loan.return',
            ['asset_id' => $asset->id, 'loan_id' => $loan->id],
            fn () => $returner->returnLoan(
                $loan,
                $request->string('actual_return_date')->toString(),
                $request->string('returned_by_name')->toString(),
                $request->filled('return_condition_note') ? $request->string('return_condition_note')->toString() : null,
                $request->user(),
            ),
        );

        if (! $written) {
            // Korban deadlock / batas tunggu kunci: InnoDB sudah membatalkan seluruh transaksi.
            Inertia::flash('toast', ['type' => 'error', 'message' => __('ui.asset_loan.flash.concurrency_retry')]);

            return back(303, fallback: route('assets.show', $asset));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('ui.asset_loan.flash.returned')]);

        return to_route('assets.show', $asset);
    }
}
