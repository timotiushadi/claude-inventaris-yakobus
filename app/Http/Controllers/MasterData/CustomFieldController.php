<?php

namespace App\Http\Controllers\MasterData;

use App\Contracts\MasterData\AssetUsageProvider;
use App\Enums\CustomFieldType;
use App\Http\Controllers\Controller;
use App\Http\Controllers\MasterData\Concerns\DiscardsMasterRows;
use App\Http\Requests\MasterData\DiscardMasterRequest;
use App\Http\Requests\MasterData\SaveCustomFieldRequest;
use App\Models\CategoryCustomField;
use App\Models\MasterCategory;
use App\Support\MasterData\FixtureAssetUsageProvider;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * SCR-L05 Custom Field per Kategori -- FR-02, checkpoint 3.3b. Admin saja
 * (`master.other.manage`, UI Blueprint §7); layar dibuka dari pohon SCR-L01.
 *
 * Field dapat didefinisikan di Kategori Induk maupun Sub-kategori. Halaman
 * memuat field yang didefinisikan tepat di kategori terpilih, ditambah
 * pratinjau gabungan yang akan tampil di form aset (Induk lebih dulu,
 * definisi Sub-kategori mengungguli, 3.3-C1). Tipe data field yang sudah
 * dipakai aset terkunci (3.3b-C).
 */
class CustomFieldController extends Controller
{
    use DiscardsMasterRows;

    public function __construct(
        protected AssetUsageProvider $usage,
    ) {}

    public function index(MasterCategory $category): Response
    {
        $counts = $this->usage->countsInActiveTenant('category_custom_fields');

        $fields = $category->customFields()->get()->map(fn (CategoryCustomField $field): array => [
            'id' => $field->id,
            'name' => $field->name,
            'data_type' => $field->data_type->value,
            'options' => $field->options ?? [],
            'is_required' => $field->is_required,
            'sort_order' => $field->sort_order,
            'is_active' => $field->is_active,
            'type_locked' => $field->typeIsLocked(),
            'usage' => $counts[$field->setRelation('category', $category)->assetUsageKey()] ?? 0,
        ]);

        return Inertia::render('master-data/custom-fields', [
            'category' => [
                'id' => $category->id,
                'label' => $this->label($category),
                'level' => $category->level,
            ],
            'categories' => $this->chooser(),
            'fields' => $fields->all(),
            'preview' => $category->effectiveCustomFields()->map(fn (array $entry): array => [
                'name' => $entry['field']->name,
                'data_type' => $entry['field']->data_type->value,
                'options' => $entry['field']->options ?? [],
                'is_required' => $entry['field']->is_required,
                'source' => $entry['source'],
            ])->all(),
            'types' => CustomFieldType::values(),
            'nextOrder' => ($category->customFields()->max('sort_order') ?? 0) + 1,
            'usingFixtureData' => $this->usage instanceof FixtureAssetUsageProvider,
        ]);
    }

    public function store(SaveCustomFieldRequest $request, MasterCategory $category): RedirectResponse
    {
        $data = $request->validated();

        $category->customFields()->create([
            ...$data,
            'sort_order' => $data['sort_order'] ?? (($category->customFields()->max('sort_order') ?? 0) + 1),
            'is_active' => true,
        ]);
        $this->flashSaved();

        return to_route('master-data.categories.custom-fields.index', $category);
    }

    public function update(SaveCustomFieldRequest $request, CategoryCustomField $customField): RedirectResponse
    {
        $data = $request->validated();

        $customField->update([...$data, 'sort_order' => $data['sort_order'] ?? $customField->sort_order]);
        $this->flashSaved();

        return to_route('master-data.categories.custom-fields.index', $customField->category);
    }

    public function destroy(DiscardMasterRequest $request): RedirectResponse
    {
        $ids = $request->ids();
        $categoryId = CategoryCustomField::query()->whereKey($ids)->value('master_category_id');

        $this->discardAndFlash(CategoryCustomField::class, $ids, 'name');

        return $categoryId === null
            ? to_route('master-data.categories.index')
            : to_route('master-data.categories.custom-fields.index', $categoryId);
    }

    /**
     * "030 · Elektronik" untuk Kategori Induk, "030 · Elektronik › Audio &
     * Sound System" untuk Sub-kategori.
     */
    private function label(MasterCategory $category): string
    {
        $parent = $category->isParent() ? $category : $category->parent;
        $label = $parent?->code.' · '.$parent?->name;

        return $category->isParent() ? $label : $label.' › '.$category->name;
    }

    /**
     * Seluruh kategori untuk pemilih di atas tabel, urut seperti pohon.
     *
     * @return list<array{id: string, label: string}>
     */
    private function chooser(): array
    {
        $list = [];

        $parents = MasterCategory::query()
            ->whereNull('parent_id')
            ->with(['children' => fn ($query) => $query->orderBy('name')])
            ->orderBy('code')
            ->get();

        foreach ($parents as $parent) {
            $list[] = ['id' => $parent->id, 'label' => $this->label($parent)];

            foreach ($parent->children as $child) {
                $list[] = ['id' => $child->id, 'label' => $this->label($child->setRelation('parent', $parent))];
            }
        }

        return $list;
    }
}
