<?php

namespace App\Http\Controllers\MasterData;

use App\Enums\TaxGroup;
use App\Http\Controllers\Controller;
use App\Http\Controllers\MasterData\Concerns\DiscardsMasterRows;
use App\Http\Requests\MasterData\ReviewTaxGroupRequest;
use App\Models\MasterCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * SCR-L12 Referensi Kelompok Pajak, checkpoint 3.3a (dipindah dari 3.2,
 * keputusan 3.2-A1).
 *
 * - Daftar Kelompok Pajak I-IV dan masa manfaatnya: daftar tetap di kode
 *   ({@see TaxGroup}), baca saja bagi semua.
 * - Penanda Review Kelompok Pajak per kategori (DD-41, AC-06, D-10): baca
 *   saja bagi selain Admin, kategori yang belum ditinjau ditandai; yang
 *   menyalakannya Admin (`master.other.manage`).
 *
 * Lihat: `master.reference.view` (PRD-10).
 */
class TaxGroupController extends Controller
{
    use DiscardsMasterRows;

    public function index(Request $request): Response
    {
        $parents = MasterCategory::query()
            ->whereNull('parent_id')
            ->with(['children' => fn ($query) => $query->orderBy('name')])
            ->orderBy('code')
            ->get();

        $rows = [];

        foreach ($parents as $parent) {
            $rows[] = $this->row($parent, $parent->name);

            foreach ($parent->children as $child) {
                $rows[] = $this->row($child->setRelation('parent', $parent), "{$parent->name} › {$child->name}");
            }
        }

        return Inertia::render('master-data/tax-groups', [
            'taxGroups' => TaxGroup::options(),
            'categories' => $rows,
            'canManage' => Gate::forUser($request->user())->allows('master.other.manage'),
        ]);
    }

    public function review(ReviewTaxGroupRequest $request, MasterCategory $category): RedirectResponse
    {
        $category->update(['tax_group_reviewed' => $request->boolean('tax_group_reviewed')]);
        $this->flashSaved();

        return to_route('master-data.tax-groups.index');
    }

    /**
     * @return array{id: string, name: string, level: int, tax_group: string|null, inherited: bool, reviewed: bool}
     */
    private function row(MasterCategory $category, string $name): array
    {
        $taxGroup = $category->effectiveValues()['default_tax_group'];

        return [
            'id' => $category->id,
            'name' => $name,
            'level' => $category->level,
            'tax_group' => $taxGroup['value'] instanceof TaxGroup ? $taxGroup['value']->value : null,
            'inherited' => $taxGroup['inherited'],
            'reviewed' => $category->tax_group_reviewed,
        ];
    }
}
