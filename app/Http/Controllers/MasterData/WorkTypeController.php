<?php

namespace App\Http\Controllers\MasterData;

use App\Contracts\MasterData\AssetUsageProvider;
use App\Http\Controllers\Controller;
use App\Http\Controllers\MasterData\Concerns\DiscardsMasterRows;
use App\Http\Requests\MasterData\DiscardMasterRequest;
use App\Http\Requests\MasterData\SaveWorkTypeRequest;
use App\Models\WorkType;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * SCR-L16 Master Jenis Pekerjaan (BR-06), checkpoint 6.2b. Layar Admin saja
 * (`can:master.other.manage`). Daftar milik tenant aktif. Jumlah pemakaian
 * dihitung dari catatan pemeliharaan internal (`asset_maintenances`, sejak 6.3a); Jenis Pekerjaan yang punya catatan
 * tidak dapat dibuang (BR-08, BR-09), hanya dinonaktifkan.
 */
class WorkTypeController extends Controller
{
    use DiscardsMasterRows;

    public function __construct(
        protected AssetUsageProvider $usage,
    ) {}

    public function index(): Response
    {
        $counts = $this->usage->countsInActiveTenant('master_work_types');

        return Inertia::render('master-data/work-types', [
            'work_types' => WorkType::query()->orderBy('name')->get()->map(fn (WorkType $workType): array => [
                'id' => $workType->id,
                'name' => $workType->name,
                'is_active' => $workType->is_active,
                'usage' => $counts[$workType->id] ?? 0,
            ])->all(),
        ]);
    }

    public function store(SaveWorkTypeRequest $request): RedirectResponse
    {
        WorkType::query()->create(['name' => $request->validated('name'), 'is_active' => true]);
        $this->flashSaved();

        return to_route('master-data.work-types.index');
    }

    public function update(SaveWorkTypeRequest $request, WorkType $workType): RedirectResponse
    {
        $workType->update($request->validated());
        $this->flashSaved();

        return to_route('master-data.work-types.index');
    }

    public function destroy(DiscardMasterRequest $request): RedirectResponse
    {
        $this->discardAndFlash(WorkType::class, $request->ids(), 'name');

        return to_route('master-data.work-types.index');
    }
}
