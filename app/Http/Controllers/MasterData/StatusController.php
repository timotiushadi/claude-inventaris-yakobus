<?php

namespace App\Http\Controllers\MasterData;

use App\Contracts\MasterData\AssetUsageProvider;
use App\Http\Controllers\Controller;
use App\Http\Controllers\MasterData\Concerns\DiscardsMasterRows;
use App\Http\Requests\MasterData\DiscardMasterRequest;
use App\Http\Requests\MasterData\SaveStatusRequest;
use App\Models\MasterStatus;
use App\Support\MasterData\FixtureAssetUsageProvider;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * SCR-L07 Master Status Aset (FR-20, BR-164, BR-165; PRD-02), checkpoint
 * 3.2. Lihat: `master.status.view` (Admin, Inventaris, Sarpras, Auditor);
 * kelola: `master.other.manage` (Admin saja, UI Blueprint §7). Pemegang
 * kapabilitas lihat saja menerima `canManage = false` -- tombol ubah tidak
 * dirender (PRD-10 aturan layar baca butir 3).
 */
class StatusController extends Controller
{
    use DiscardsMasterRows;

    public function __construct(
        protected AssetUsageProvider $usage,
    ) {}

    public function index(Request $request): Response
    {
        $counts = $this->usage->countsInActiveTenant('master_statuses');

        return Inertia::render('master-data/statuses', [
            'statuses' => MasterStatus::query()->orderByDesc('is_system')->orderBy('created_at')->orderBy('name')->get()
                ->map(fn (MasterStatus $status): array => [
                    'id' => $status->id,
                    'name' => $status->name,
                    'is_system' => $status->is_system,
                    'is_active' => $status->is_active,
                    'dihitung_aset_aktif' => $status->dihitung_aset_aktif,
                    'wajib_diaudit' => $status->wajib_diaudit,
                    'mengunci_transaksi' => $status->mengunci_transaksi,
                    'usage' => $counts[$status->code] ?? 0,
                ])->all(),
            'canManage' => Gate::forUser($request->user())->allows('master.other.manage'),
            'usingFixtureData' => $this->usage instanceof FixtureAssetUsageProvider,
        ]);
    }

    public function store(SaveStatusRequest $request): RedirectResponse
    {
        MasterStatus::query()->create([...$request->validated(), 'is_system' => false, 'is_active' => true]);
        $this->flashSaved();

        return to_route('master-data.statuses.index');
    }

    public function update(SaveStatusRequest $request, MasterStatus $status): RedirectResponse
    {
        $status->update($request->validated());
        $this->flashSaved();

        return to_route('master-data.statuses.index');
    }

    public function destroy(DiscardMasterRequest $request): RedirectResponse
    {
        $this->discardAndFlash(MasterStatus::class, $request->ids(), 'name');

        return to_route('master-data.statuses.index');
    }
}
