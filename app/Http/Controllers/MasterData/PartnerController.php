<?php

namespace App\Http\Controllers\MasterData;

use App\Contracts\MasterData\AssetUsageProvider;
use App\Http\Controllers\Controller;
use App\Http\Controllers\MasterData\Concerns\DiscardsMasterRows;
use App\Http\Requests\MasterData\DiscardMasterRequest;
use App\Http\Requests\MasterData\SavePartnerRequest;
use App\Models\Concerns\IsMasterData;
use App\Models\Partner;
use App\Policies\PartnerPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * SCR-L09 Master Mitra (BR-152, FR-11), checkpoint 3.5. Lihat:
 * `master.reference.view` (beberapa role, PRD-10); kelola: Admin **tenant SY
 * saja** lewat {@see PartnerPolicy} -- tenant lain menerima
 * `canManage = false` walau memegang `master.partner.manage` (BR-152).
 *
 * Kolom pemakaian tidak dirender (UI Blueprint SCR-L09 tidak memuatnya);
 * `AssetUsageProvider` tetap dipanggil tidak langsung lewat
 * {@see IsMasterData::isInUse()} saat baris dibuang.
 */
class PartnerController extends Controller
{
    use DiscardsMasterRows;

    public function index(Request $request): Response
    {
        return Inertia::render('master-data/partners', [
            'partners' => Partner::query()->orderBy('name')->get()->map(fn (Partner $partner): array => [
                'id' => $partner->id,
                'name' => $partner->name,
                'role' => $partner->role,
                'work_category' => $partner->work_category,
                'bank_account' => $partner->bank_account,
                'contact_pic' => $partner->contact_pic,
                'phone' => $partner->phone,
                'address' => $partner->address,
                'is_active' => $partner->is_active,
            ])->all(),
            'canManage' => Gate::forUser($request->user())->allows('manage', Partner::class),
        ]);
    }

    public function store(SavePartnerRequest $request): RedirectResponse
    {
        Partner::query()->create([...$request->safe()->except('is_active'), 'is_active' => true]);
        $this->flashSaved();

        return to_route('master-data.partners.index');
    }

    /**
     * Tambah Mitra Supplier dari draft aset (BR-152 tetap berlaku: hanya
     * Admin tenant SY lewat {@see PartnerPolicy}). Aturan isian sama dengan
     * {@see store()}; kembali ke wizard dan mem-flash `created_partner` supaya
     * Mitra baru langsung terpilih.
     */
    public function storeFromWizard(SavePartnerRequest $request): RedirectResponse
    {
        $partner = Partner::query()->create([
            ...$request->safe()->except(['is_active', 'role', 'work_category']),
            'role' => Partner::ROLE_SUPPLIER,
            'is_active' => true,
        ]);
        Inertia::flash('created_partner', ['id' => $partner->id]);

        return back();
    }

    public function update(SavePartnerRequest $request, Partner $partner): RedirectResponse
    {
        $partner->update($request->validated());
        $this->flashSaved();

        return to_route('master-data.partners.index');
    }

    public function destroy(DiscardMasterRequest $request): RedirectResponse
    {
        $this->discardAndFlash(Partner::class, $request->ids(), 'name');

        return to_route('master-data.partners.index');
    }
}
