<?php

namespace App\Http\Controllers\MasterData;

use App\Contracts\MasterData\AssetUsageProvider;
use App\Http\Controllers\Controller;
use App\Http\Controllers\MasterData\Concerns\DiscardsMasterRows;
use App\Http\Requests\MasterData\DiscardMasterRequest;
use App\Http\Requests\MasterData\SaveBorrowerRequest;
use App\Models\Borrower;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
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
        $canManage = Gate::forUser($request->user())->allows('master.other.manage');
        $borrowers = Borrower::query()->with('internalTenant:id,code')->orderBy('name')->get();

        return Inertia::render('master-data/borrowers', [
            'borrowers' => $borrowers->map(fn (Borrower $borrower): array => [
                'id' => $borrower->id,
                'name' => $borrower->name,
                'institution' => $borrower->institution,
                'phone' => $borrower->phone,
                'address' => $borrower->address,
                'is_active' => $borrower->is_active,
                'internal_tenant_id' => $borrower->internal_tenant_id,
                'internal_tenant' => $borrower->internalTenant === null ? null : ['code' => $borrower->internalTenant->code],
                'usage' => $counts[$borrower->id] ?? 0,
            ])->all(),
            'canManage' => $canManage,
            // Pilihan tenant sasaran Peminjam Internal (5.5b): hanya bagi pemegang `master.other.manage`.
            'tenant_options' => $canManage ? $this->tenantOptions($borrowers->pluck('internal_tenant_id')->filter()->unique()->values()->all()) : null,
        ]);
    }

    /**
     * Tenant yang boleh dijadikan sasaran: semua tenant AKTIF selain tenant aktif. Nilai yang
     * sedang terpasang pada baris tetap tampil walau tenantnya nonaktif/terhapus (`inactive`),
     * supaya form tidak menghapus penandanya diam-diam.
     *
     * @param  array<int, mixed>  $attachedIds
     * @return array<int, array{id: string, code: string, name: string, inactive: bool}>
     */
    protected function tenantOptions(array $attachedIds): array
    {
        $activeId = app(TenantContext::class)->id();

        return Tenant::query()->withTrashed()
            ->where('id', '!=', $activeId)
            ->where(function ($query) use ($attachedIds): void {
                $query->where(fn ($usable) => $usable->where('is_active', true)->whereNull('deleted_at'))
                    ->orWhereIn('id', $attachedIds);
            })
            ->orderBy('code')
            ->get()
            ->map(fn (Tenant $tenant): array => [
                'id' => $tenant->id,
                'code' => $tenant->code,
                'name' => $tenant->name,
                'inactive' => ! $tenant->is_active || $tenant->trashed(),
            ])->all();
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
