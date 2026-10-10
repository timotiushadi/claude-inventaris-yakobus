<?php

namespace App\Http\Controllers\MasterData;

use App\Contracts\MasterData\AssetUsageProvider;
use App\Http\Controllers\Controller;
use App\Http\Controllers\MasterData\Concerns\DiscardsMasterRows;
use App\Http\Requests\MasterData\DiscardMasterRequest;
use App\Http\Requests\MasterData\SaveStatusRequest;
use App\Models\MasterStatus;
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
                    'usage' => $counts[$status->id] ?? 0,
                ])->all(),
            'canManage' => Gate::forUser($request->user())->allows('master.other.manage'),
        ]);
    }

    public function store(SaveStatusRequest $request): RedirectResponse
    {
        $saved = $this->guardedWrite(
            'status.store',
            ['name' => $request->validated('name')],
            fn () => MasterStatus::query()->create([...$request->validated(), 'is_system' => false, 'is_active' => true]),
        );

        return $this->finish($saved, saved: true);
    }

    public function update(SaveStatusRequest $request, MasterStatus $status): RedirectResponse
    {
        $saved = $this->guardedWrite('status.update', ['status_id' => $status->id], fn () => $status->update($request->validated()));

        return $this->finish($saved, saved: true);
    }

    public function destroy(DiscardMasterRequest $request): RedirectResponse
    {
        $ids = $request->ids();
        $done = $this->guardedWrite('status.destroy', ['status_ids' => $ids], fn () => $this->discardAndFlash(MasterStatus::class, $ids, 'name'));

        return $this->finish($done);
    }

    /**
     * Gagal karena kegagalan proses: kembali ke halaman asal dengan toast galat (tanpa 500).
     */
    private function finish(bool $done, bool $saved = false): RedirectResponse
    {
        if (! $done) {
            return back(303, fallback: route('master-data.statuses.index'));
        }

        if ($saved) {
            $this->flashSaved();
        }

        return to_route('master-data.statuses.index');
    }
}
