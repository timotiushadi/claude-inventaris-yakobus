<?php

namespace App\Http\Controllers\MasterData;

use App\Contracts\MasterData\AssetUsageProvider;
use App\Http\Controllers\Controller;
use App\Http\Controllers\MasterData\Concerns\DiscardsMasterRows;
use App\Http\Requests\MasterData\DiscardMasterRequest;
use App\Http\Requests\MasterData\SaveDivisionRequest;
use App\Models\Division;
use App\Support\MasterData\FixtureAssetUsageProvider;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * SCR-L14 Master Divisi Pengelola (BR-62), checkpoint 3.4. Layar Admin saja
 * (`can:master.other.manage`). Daftar milik tenant aktif; jumlah divisi tidak
 * dibatasi -- catatan "Kapel JP hanya dua divisi" hanya keterangan di layar.
 */
class DivisionController extends Controller
{
    use DiscardsMasterRows;

    public function __construct(
        protected AssetUsageProvider $usage,
    ) {}

    public function index(): Response
    {
        $counts = $this->usage->countsInActiveTenant('divisions');

        return Inertia::render('master-data/divisions', [
            'divisions' => Division::query()->orderBy('name')->get()->map(fn (Division $division): array => [
                'id' => $division->id,
                'name' => $division->name,
                'is_active' => $division->is_active,
                'usage' => $counts[$division->name] ?? 0,
            ])->all(),
            'usingFixtureData' => $this->usage instanceof FixtureAssetUsageProvider,
        ]);
    }

    public function store(SaveDivisionRequest $request): RedirectResponse
    {
        Division::query()->create(['name' => $request->validated('name'), 'is_active' => true]);
        $this->flashSaved();

        return to_route('master-data.divisions.index');
    }

    public function update(SaveDivisionRequest $request, Division $division): RedirectResponse
    {
        $division->update($request->validated());
        $this->flashSaved();

        return to_route('master-data.divisions.index');
    }

    public function destroy(DiscardMasterRequest $request): RedirectResponse
    {
        $this->discardAndFlash(Division::class, $request->ids(), 'name');

        return to_route('master-data.divisions.index');
    }
}
