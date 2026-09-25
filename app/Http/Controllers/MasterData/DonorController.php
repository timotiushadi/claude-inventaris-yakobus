<?php

namespace App\Http\Controllers\MasterData;

use App\Contracts\MasterData\DonorVisibilityProvider;
use App\Http\Controllers\Controller;
use App\Http\Controllers\MasterData\Concerns\DiscardsMasterRows;
use App\Http\Requests\MasterData\DiscardMasterRequest;
use App\Http\Requests\MasterData\SaveDonorRequest;
use App\Models\Donor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * SCR-L10 Master Donatur (BR-151, FR-11), checkpoint 3.5. Lihat:
 * `master.reference.view`; kelola: `master.donor.manage` (Admin, tanpa
 * batasan tenant -- beda dari Mitra/BR-152).
 *
 * Visibilitas (bukan wewenang kelola) disaring per tenant lewat
 * {@see DonorVisibilityProvider}: SY melihat seluruh baris, Stasi/Kapel
 * hanya donatur yang tercatat pernah menyumbang aset ke tenant itu (BR-151).
 */
class DonorController extends Controller
{
    use DiscardsMasterRows;

    public function __construct(
        protected DonorVisibilityProvider $visibility,
    ) {}

    public function index(Request $request): Response
    {
        return Inertia::render('master-data/donors', [
            'donors' => Donor::query()->orderBy('name')->get()
                ->filter(fn (Donor $donor): bool => $this->visibility->isVisibleInActiveTenant($donor->name))
                ->values()
                ->map(fn (Donor $donor): array => [
                    'id' => $donor->id,
                    'name' => $donor->name,
                    'phone' => $donor->phone,
                    'address' => $donor->address,
                    'is_active' => $donor->is_active,
                ])->all(),
            'canManage' => Gate::forUser($request->user())->allows('master.donor.manage'),
        ]);
    }

    public function store(SaveDonorRequest $request): RedirectResponse
    {
        Donor::query()->create([...$request->safe()->except('is_active'), 'is_active' => true]);
        $this->flashSaved();

        return to_route('master-data.donors.index');
    }

    public function update(SaveDonorRequest $request, Donor $donor): RedirectResponse
    {
        $donor->update($request->validated());
        $this->flashSaved();

        return to_route('master-data.donors.index');
    }

    public function destroy(DiscardMasterRequest $request): RedirectResponse
    {
        $this->discardAndFlash(Donor::class, $request->ids(), 'name');

        return to_route('master-data.donors.index');
    }
}
