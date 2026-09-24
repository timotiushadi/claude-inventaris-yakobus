<?php

namespace App\Http\Controllers\MasterData;

use App\Contracts\MasterData\AssetUsageProvider;
use App\Http\Controllers\Controller;
use App\Http\Controllers\MasterData\Concerns\DiscardsMasterRows;
use App\Http\Requests\MasterData\DiscardMasterRequest;
use App\Http\Requests\MasterData\SaveBorrowerRequest;
use App\Models\Borrower;
use App\Support\MasterData\FixtureAssetUsageProvider;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * SCR-L11 Master Peminjam (BR-148, BR-155, DD-30, DD-40), checkpoint 3.4.
 * Lihat: `master.borrower.view` (Admin, Inventaris, Sarpras); kelola:
 * `master.other.manage` (Admin saja, UI Blueprint §7). Pemegang kapabilitas
 * lihat saja menerima `canManage = false` -- tombol ubah tidak dirender.
 *
 * Entri "Internal — Tenant [Kode]" (BR-155) di-seed dan diperlakukan seperti
 * baris lain: Admin boleh mengubahnya.
 */
class BorrowerController extends Controller
{
    use DiscardsMasterRows;

    public function __construct(
        protected AssetUsageProvider $usage,
    ) {}

    public function index(Request $request): Response
    {
        $counts = $this->usage->countsInActiveTenant('borrowers');

        return Inertia::render('master-data/borrowers', [
            'borrowers' => Borrower::query()->orderBy('name')->get()->map(fn (Borrower $borrower): array => [
                'id' => $borrower->id,
                'name' => $borrower->name,
                'institution' => $borrower->institution,
                'phone' => $borrower->phone,
                'address' => $borrower->address,
                'is_active' => $borrower->is_active,
                'usage' => $counts[$borrower->name] ?? 0,
            ])->all(),
            'canManage' => Gate::forUser($request->user())->allows('master.other.manage'),
            'usingFixtureData' => $this->usage instanceof FixtureAssetUsageProvider,
        ]);
    }

    public function store(SaveBorrowerRequest $request): RedirectResponse
    {
        Borrower::query()->create([...$request->safe()->except('is_active'), 'is_active' => true]);
        $this->flashSaved();

        return to_route('master-data.borrowers.index');
    }

    public function update(SaveBorrowerRequest $request, Borrower $borrower): RedirectResponse
    {
        $borrower->update($request->validated());
        $this->flashSaved();

        return to_route('master-data.borrowers.index');
    }

    public function destroy(DiscardMasterRequest $request): RedirectResponse
    {
        $this->discardAndFlash(Borrower::class, $request->ids(), 'name');

        return to_route('master-data.borrowers.index');
    }
}
