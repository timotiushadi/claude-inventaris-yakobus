<?php

namespace App\Http\Controllers\MasterData;

use App\Contracts\MasterData\AssetUsageProvider;
use App\Http\Controllers\Controller;
use App\Http\Controllers\MasterData\Concerns\DiscardsMasterRows;
use App\Http\Requests\MasterData\DiscardMasterRequest;
use App\Http\Requests\MasterData\SaveTransferReasonRequest;
use App\Models\TransferReason;
use App\Support\MasterData\FixtureAssetUsageProvider;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * SCR-L08 Master Alasan Pemindahan (BR-141, DD-31), checkpoint 3.4. Layar
 * Admin saja (`can:master.other.manage`). Daftar milik tenant aktif; isi awal
 * dari seed usulan PRD-05.
 */
class TransferReasonController extends Controller
{
    use DiscardsMasterRows;

    public function __construct(
        protected AssetUsageProvider $usage,
    ) {}

    public function index(): Response
    {
        $counts = $this->usage->countsInActiveTenant('master_transfer_reasons');

        return Inertia::render('master-data/transfer-reasons', [
            'reasons' => TransferReason::query()->orderBy('name')->get()->map(fn (TransferReason $reason): array => [
                'id' => $reason->id,
                'name' => $reason->name,
                'is_active' => $reason->is_active,
                'usage' => $counts[$reason->name] ?? 0,
            ])->all(),
            'usingFixtureData' => $this->usage instanceof FixtureAssetUsageProvider,
        ]);
    }

    public function store(SaveTransferReasonRequest $request): RedirectResponse
    {
        TransferReason::query()->create(['name' => $request->validated('name'), 'is_active' => true]);
        $this->flashSaved();

        return to_route('master-data.transfer-reasons.index');
    }

    public function update(SaveTransferReasonRequest $request, TransferReason $transferReason): RedirectResponse
    {
        $transferReason->update($request->validated());
        $this->flashSaved();

        return to_route('master-data.transfer-reasons.index');
    }

    public function destroy(DiscardMasterRequest $request): RedirectResponse
    {
        $this->discardAndFlash(TransferReason::class, $request->ids(), 'name');

        return to_route('master-data.transfer-reasons.index');
    }
}
