<?php

namespace App\Models;

use App\Contracts\MasterData\AssetUsageProvider;
use App\Contracts\MasterData\MasterRecord;
use App\Enums\TaxGroup;
use App\Exceptions\CategoryStructureException;
use App\Models\Concerns\IsMasterData;
use App\Models\Concerns\RecordsSharedMasterWrites;
use App\Models\Scopes\TenantScope;
use Database\Factories\MasterCategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Master Kategori dua level pertama (FR-01, PRD-01), SCR-L01-L03,
 * checkpoint 3.3a. Jenis Barang (L3, {@see MasterItem}) dan Custom Field
 * ({@see CategoryCustomField}) ditambahkan di 3.3b.
 *
 * - Kategori Induk (level 1): kode tiga digit kelipatan sepuluh (BR-03,
 *   BR-162, 3.3-A1), mengisi seluruh kolom yang diwariskan.
 * - Sub-kategori (level 2): tanpa kode; kolom yang diwariskan boleh kosong
 *   dan kosong berarti "ikuti Kategori Induk" (BR-174). Nilai yang berlaku
 *   dibaca lewat {@see effectiveValues()} -- satu-satunya aturan pewarisan
 *   (database-schema.md §3). Nilai di aset mengungguli keduanya (BR-161) dan
 *   disalin saat aset dibuat (BR-171) -- itu urusan Fase 4.
 *
 * Kode Kategori Induk terkunci begitu terpakai aset (BR-03, SCR-L02).
 * Sub-kategori tidak dapat dipindah ke Kategori Induk lain. Keduanya
 * ditolak di event model.
 *
 * Kunci alami untuk {@see AssetUsageProvider}: kode untuk Kategori Induk,
 * `{kode induk}/{nama}` untuk Sub-kategori. Aset hanya menempel pada
 * Sub-kategori, jadi pemakaian Kategori Induk = pemakaian anak-anaknya.
 *
 * @property string $id
 * @property string|null $parent_id
 * @property int $level
 * @property string|null $code
 * @property string $name
 * @property string|null $master_unit_id
 * @property bool|null $requires_photo
 * @property int|null $default_useful_life_years
 * @property TaxGroup|null $default_tax_group
 * @property bool $tax_group_reviewed
 * @property bool|null $needs_maintenance_schedule
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read MasterCategory|null $parent
 * @property-read Collection<int, MasterCategory> $children
 * @property-read MasterUnit|null $unit
 * @property-read Collection<int, MasterItem> $items
 * @property-read Collection<int, CategoryCustomField> $customFields
 */
#[Fillable([
    'parent_id', 'code', 'name', 'master_unit_id', 'requires_photo', 'default_useful_life_years',
    'default_tax_group', 'tax_group_reviewed', 'needs_maintenance_schedule', 'is_active',
])]
class MasterCategory extends Model implements MasterRecord
{
    /** @use HasFactory<MasterCategoryFactory> */
    use HasFactory, HasUuids, IsMasterData, RecordsSharedMasterWrites {
        IsMasterData::isUsedByAssets as protected isUsedByAssetsDirectly;
    }

    public const LEVEL_PARENT = 1;

    public const LEVEL_SUB = 2;

    /**
     * Kolom yang diwariskan Kategori Induk ke Sub-kategori (BR-174).
     *
     * @var list<string>
     */
    public const INHERITED = [
        'master_unit_id',
        'requires_photo',
        'default_useful_life_years',
        'default_tax_group',
        'needs_maintenance_schedule',
    ];

    protected static function booted(): void
    {
        static::creating(function (MasterCategory $category): void {
            $category->level = $category->parent_id === null ? self::LEVEL_PARENT : self::LEVEL_SUB;

            if ($category->level === self::LEVEL_SUB && $category->code !== null) {
                throw CategoryStructureException::codeOnlyOnParent($category->name);
            }
        });

        static::updating(function (MasterCategory $category): void {
            if ($category->isDirty('parent_id') || $category->isDirty('level')) {
                throw CategoryStructureException::parentFixed($category->name);
            }

            if ($category->isDirty('code')) {
                if ($category->level === self::LEVEL_SUB) {
                    throw CategoryStructureException::codeOnlyOnParent($category->name);
                }

                if ($category->codeIsLocked()) {
                    throw CategoryStructureException::codeLocked((string) $category->getOriginal('code'));
                }
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'level' => 'integer',
            'requires_photo' => 'boolean',
            'default_useful_life_years' => 'integer',
            'default_tax_group' => TaxGroup::class,
            'tax_group_reviewed' => 'boolean',
            'needs_maintenance_schedule' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<MasterCategory, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(MasterCategory::class, 'parent_id')->withTrashed();
    }

    /**
     * Sub-kategori yang belum dibuang.
     *
     * @return HasMany<MasterCategory, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(MasterCategory::class, 'parent_id');
    }

    /**
     * Satuan tetap terbaca walau sudah dibuang (BR-08).
     *
     * @return BelongsTo<MasterUnit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(MasterUnit::class, 'master_unit_id')->withTrashed();
    }

    /**
     * Jenis Barang di Sub-kategori ini -- hanya milik tenant aktif (BR-10).
     *
     * @return HasMany<MasterItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(MasterItem::class, 'master_category_id');
    }

    /**
     * Custom Field yang didefinisikan tepat di kategori ini, urut tampil.
     *
     * @return HasMany<CategoryCustomField, $this>
     */
    public function customFields(): HasMany
    {
        return $this->hasMany(CategoryCustomField::class, 'master_category_id')->orderBy('sort_order')->orderBy('name');
    }

    public function isParent(): bool
    {
        return $this->level === self::LEVEL_PARENT;
    }

    public function assetUsageKey(): string
    {
        if ($this->isParent()) {
            return (string) $this->code;
        }

        return $this->parent?->code.'/'.$this->name;
    }

    /**
     * Kode Kategori Induk sudah dipakai pada nomor aset di tenant mana pun
     * (BR-03) -- sejak itu kodenya tidak boleh berubah.
     */
    public function codeIsLocked(): bool
    {
        return $this->isParent() && $this->isUsedByAssets();
    }

    /**
     * Nilai yang berlaku untuk aset baru di bawah kategori ini, beserta
     * asalnya (BR-174, panel "Nilai yang berlaku" SCR-L03). Kategori Induk
     * selalu memakai nilainya sendiri.
     *
     * @return array<string, array{value: mixed, inherited: bool}>
     */
    public function effectiveValues(): array
    {
        $values = [];

        foreach (self::INHERITED as $column) {
            $own = $this->getAttribute($column);
            $inherited = $own === null && ! $this->isParent();

            $values[$column] = [
                'value' => $inherited ? $this->parent?->getAttribute($column) : $own,
                'inherited' => $inherited,
            ];
        }

        return $values;
    }

    /**
     * Custom Field yang berlaku di form aset kategori ini (FR-02, 3.3-C1):
     * field Kategori Induk lebih dulu dalam urutannya, lalu field
     * Sub-kategori. Field Sub-kategori yang namanya sama (huruf besar/kecil
     * diabaikan) menggantikan definisi Induk di posisi yang sama. Field
     * nonaktif tidak ikut -- tidak ditawarkan untuk data baru.
     *
     * @return Collection<int, array{field: CategoryCustomField, source: string}>
     */
    public function effectiveCustomFields(): Collection
    {
        $active = fn (MasterCategory $category): Collection => $category->customFields()->where('is_active', true)->get();

        if ($this->isParent()) {
            return $this->tagged($active($this), 'parent');
        }

        $merged = $this->parent === null
            ? collect()
            : $this->tagged($active($this->parent), 'parent');

        foreach ($active($this) as $own) {
            $position = $merged->search(
                fn (array $entry): bool => mb_strtolower($entry['field']->name) === mb_strtolower($own->name),
            );

            if ($position === false) {
                $merged->push(['field' => $own, 'source' => 'sub']);
            } else {
                $merged->put($position, ['field' => $own, 'source' => 'sub']);
            }
        }

        return $merged->values();
    }

    /**
     * Aset hanya menempel pada Sub-kategori; Kategori Induk dipakai aset
     * bila salah satu anaknya dipakai.
     */
    protected function isUsedByAssets(): bool
    {
        if ($this->isParent()) {
            return $this->children()->get()->contains(fn (MasterCategory $child): bool => $child->isUsedByAssetsDirectly());
        }

        return $this->isUsedByAssetsDirectly();
    }

    /**
     * @param  Collection<int, CategoryCustomField>  $fields
     * @param  string  $source  'parent' atau 'sub'
     * @return Collection<int, array{field: CategoryCustomField, source: string}>
     */
    private function tagged(Collection $fields, string $source): Collection
    {
        return $fields->map(fn (CategoryCustomField $field): array => ['field' => $field, 'source' => $source])->values();
    }

    /**
     * Tidak dapat dibuang selama masih dirujuk master lain (BR-09): Kategori
     * Induk yang punya Sub-kategori, kategori yang punya Custom Field, dan
     * Sub-kategori yang punya Jenis Barang di tenant mana pun -- Sub-kategori
     * bersama seluruh tenant, jadi Jenis Barang tenant lain ikut dihitung.
     */
    protected function isUsedByOtherMasters(): bool
    {
        if ($this->isParent() && $this->children()->exists()) {
            return true;
        }

        if ($this->customFields()->exists()) {
            return true;
        }

        return ! $this->isParent()
            && MasterItem::query()->withoutGlobalScope(TenantScope::class)->where('master_category_id', $this->id)->exists();
    }
}
