<?php

namespace App\Http\Controllers\MasterData;

use App\Contracts\MasterData\AssetUsageProvider;
use App\Enums\TaxGroup;
use App\Http\Controllers\Controller;
use App\Http\Controllers\MasterData\Concerns\DiscardsMasterRows;
use App\Http\Requests\MasterData\DiscardMasterRequest;
use App\Http\Requests\MasterData\SaveParentCategoryRequest;
use App\Http\Requests\MasterData\SaveSubcategoryRequest;
use App\Models\MasterCategory;
use App\Models\MasterItem;
use App\Models\MasterUnit;
use App\Support\MasterData\FixtureAssetUsageProvider;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * SCR-L01 pohon Master Kategori tiga level, SCR-L02 form Kategori Induk,
 * SCR-L03 form Sub-kategori -- FR-01, checkpoint 3.3a; Jenis Barang (level
 * 3, milik tenant aktif) ditambahkan di 3.3b dan ditulis lewat
 * {@see ItemController}.
 *
 * Lihat: `master.category.view` (seluruh role, PRD-10); kelola kategori:
 * `master.other.manage` (Admin saja, UI Blueprint §7). Pemegang kapabilitas
 * lihat saja menerima `canManage = false`. Menambah dan mengganti nama Jenis
 * Barang mengikuti `master.item-type.create` (`canEditItems`, 3.3b-A).
 *
 * Jumlah aset = tenant aktif (UI Blueprint §0.1). Aset hanya menempel pada
 * Sub-kategori; angka Kategori Induk = jumlah anak-anaknya. Angka Jenis
 * Barang dibaca dari bagian `master_items` fixture.
 */
class CategoryController extends Controller
{
    use DiscardsMasterRows;

    public function __construct(
        protected AssetUsageProvider $usage,
    ) {}

    public function index(Request $request): Response
    {
        $counts = $this->usage->countsInActiveTenant('master_categories');
        $itemCounts = $this->usage->countsInActiveTenant('master_items');
        $items = MasterItem::query()->orderBy('name')->get()->groupBy('master_category_id');

        $parents = MasterCategory::query()
            ->whereNull('parent_id')
            ->with(['unit', 'children' => fn ($query) => $query->orderBy('name'), 'children.unit'])
            ->orderBy('code')
            ->get();

        return Inertia::render('master-data/categories', [
            'categories' => $parents->map(function (MasterCategory $parent) use ($counts, $itemCounts, $items): array {
                $children = $parent->children->map(function (MasterCategory $child) use ($parent, $counts, $itemCounts, $items): array {
                    $child->setRelation('parent', $parent);

                    return [
                        ...$this->row($child),
                        'usage' => $counts[$child->assetUsageKey()] ?? 0,
                        'items' => ($items->get($child->id) ?? collect())->map(fn (MasterItem $item): array => [
                            'id' => $item->id,
                            'name' => $item->name,
                            'is_active' => $item->is_active,
                            'usage' => $itemCounts[$item->setRelation('category', $child)->assetUsageKey()] ?? 0,
                        ])->values()->all(),
                    ];
                });

                return [
                    ...$this->row($parent),
                    'code' => $parent->code,
                    'code_locked' => $parent->codeIsLocked(),
                    'usage' => $children->sum('usage'),
                    'children' => $children->all(),
                ];
            })->all(),
            'units' => MasterUnit::query()->orderBy('name')->get()->map(fn (MasterUnit $unit): array => [
                'id' => $unit->id,
                'name' => $unit->name,
                'is_active' => $unit->is_active,
            ])->all(),
            'taxGroups' => TaxGroup::options(),
            'canManage' => Gate::forUser($request->user())->allows('master.other.manage'),
            'canEditItems' => Gate::forUser($request->user())->allows('master.item-type.create'),
            'usingFixtureData' => $this->usage instanceof FixtureAssetUsageProvider,
        ]);
    }

    public function store(SaveParentCategoryRequest $request): RedirectResponse
    {
        MasterCategory::query()->create([...$request->validated(), 'is_active' => true]);
        $this->flashSaved();

        return to_route('master-data.categories.index');
    }

    public function update(SaveParentCategoryRequest $request, MasterCategory $category): RedirectResponse
    {
        abort_unless($category->isParent(), 404);

        $category->update($request->validated());
        $this->flashSaved();

        return to_route('master-data.categories.index');
    }

    public function storeSubcategory(SaveSubcategoryRequest $request, MasterCategory $category): RedirectResponse
    {
        abort_unless($category->isParent(), 404);

        MasterCategory::query()->create([...$request->validated(), 'parent_id' => $category->id, 'is_active' => true]);
        $this->flashSaved();

        return to_route('master-data.categories.index');
    }

    public function updateSubcategory(SaveSubcategoryRequest $request, MasterCategory $subcategory): RedirectResponse
    {
        abort_if($subcategory->isParent(), 404);

        $subcategory->update($request->validated());
        $this->flashSaved();

        return to_route('master-data.categories.index');
    }

    public function destroy(DiscardMasterRequest $request): RedirectResponse
    {
        $this->discardAndFlash(MasterCategory::class, $request->ids(), 'name');

        return to_route('master-data.categories.index');
    }

    /**
     * Nilai milik baris itu sendiri (kosong di Sub-kategori = ikuti induk)
     * beserta nilai yang berlaku untuk aset baru (BR-174).
     *
     * @return array<string, mixed>
     */
    private function row(MasterCategory $category): array
    {
        $effective = $category->effectiveValues();
        $unitOwner = $effective['master_unit_id']['inherited'] ? $category->parent : $category;
        $taxGroup = $effective['default_tax_group']['value'];

        return [
            'id' => $category->id,
            'name' => $category->name,
            'is_active' => $category->is_active,
            'tax_group_reviewed' => $category->tax_group_reviewed,
            'own' => [
                'master_unit_id' => $category->master_unit_id,
                'requires_photo' => $category->requires_photo,
                'default_useful_life_years' => $category->default_useful_life_years,
                'default_tax_group' => $category->default_tax_group?->value,
                'needs_maintenance_schedule' => $category->needs_maintenance_schedule,
            ],
            'effective' => [
                'unit_name' => $unitOwner?->unit?->name,
                'requires_photo' => $effective['requires_photo']['value'],
                'default_useful_life_years' => $effective['default_useful_life_years']['value'],
                'default_tax_group' => $taxGroup instanceof TaxGroup ? $taxGroup->value : null,
                'needs_maintenance_schedule' => $effective['needs_maintenance_schedule']['value'],
            ],
            'inherited' => array_map(fn (array $value): bool => $value['inherited'], $effective),
        ];
    }
}
