<?php

namespace App\Http\Controllers\MasterData;

use App\Contracts\MasterData\AssetUsageProvider;
use App\Http\Controllers\Controller;
use App\Http\Controllers\MasterData\Concerns\DiscardsMasterRows;
use App\Http\Requests\MasterData\DiscardMasterRequest;
use App\Http\Requests\MasterData\SaveUnitRequest;
use App\Models\MasterUnit;
use App\Support\MasterData\FixtureAssetUsageProvider;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * SCR-L06 Master Satuan Hitung (FR-01, BR-177, DD-51), checkpoint 3.2.
 * Seluruh rute digerbangi `can:master.other.manage` -- layar Admin saja
 * (UI Blueprint §7), tanpa kapabilitas lihat terpisah.
 *
 * Jumlah pemakaian = aset tenant aktif (UI Blueprint §0.1) lewat
 * {@see AssetUsageProvider}; pemakaian oleh kategori menyusul di 3.3.
 */
class UnitController extends Controller
{
    use DiscardsMasterRows;

    public function __construct(
        protected AssetUsageProvider $usage,
    ) {}

    public function index(): Response
    {
        $counts = $this->usage->countsInActiveTenant('master_units');

        return Inertia::render('master-data/units', [
            'units' => MasterUnit::query()->orderBy('name')->get()->map(fn (MasterUnit $unit): array => [
                'id' => $unit->id,
                'name' => $unit->name,
                'is_active' => $unit->is_active,
                'usage' => $counts[$unit->code] ?? 0,
            ])->all(),
            'usingFixtureData' => $this->usage instanceof FixtureAssetUsageProvider,
        ]);
    }

    public function store(SaveUnitRequest $request): RedirectResponse
    {
        MasterUnit::query()->create(['name' => $request->validated('name'), 'is_active' => true]);
        $this->flashSaved();

        return to_route('master-data.units.index');
    }

    public function update(SaveUnitRequest $request, MasterUnit $unit): RedirectResponse
    {
        $unit->update($request->validated());
        $this->flashSaved();

        return to_route('master-data.units.index');
    }

    public function destroy(DiscardMasterRequest $request): RedirectResponse
    {
        $this->discardAndFlash(MasterUnit::class, $request->ids(), 'name');

        return to_route('master-data.units.index');
    }
}
