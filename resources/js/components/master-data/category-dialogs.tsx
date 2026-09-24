import { router } from '@inertiajs/react';
import { useState } from 'react';
import CategoryController from '@/actions/App/Http/Controllers/MasterData/CategoryController';
import InputError from '@/components/input-error';
import { BooleanField } from '@/components/master-data/boolean-field';
import type { ChoiceOption } from '@/components/master-data/choice-field';
import { ChoiceField, INHERIT } from '@/components/master-data/choice-field';
import { MasterEditDialog } from '@/components/master-data/master-edit-dialog';
import { ScopeNotice } from '@/components/master-data/scope-notice';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/lib/translations';

/** Kolom yang diwariskan Kategori Induk ke Sub-kategori (BR-174). */
export type InheritedValues = {
    master_unit_id: string | null;
    requires_photo: boolean | null;
    default_useful_life_years: number | null;
    default_tax_group: string | null;
    needs_maintenance_schedule: boolean | null;
};

export type CategoryRow = {
    id: string;
    name: string;
    is_active: boolean;
    tax_group_reviewed: boolean;
    /** Nilai milik baris itu sendiri; `null` di Sub-kategori = ikuti induk. */
    own: InheritedValues;
    /** Nilai yang berlaku untuk aset baru. */
    effective: {
        unit_name: string | null;
        requires_photo: boolean | null;
        default_useful_life_years: number | null;
        default_tax_group: string | null;
        needs_maintenance_schedule: boolean | null;
    };
    inherited: Record<keyof InheritedValues, boolean>;
    usage: number;
};

export type ParentCategory = CategoryRow & {
    code: string;
    code_locked: boolean;
    children: CategoryRow[];
};

export type Unit = { id: string; name: string; is_active: boolean };

export type TaxGroupOption = { value: string; years: number };

type Choices = {
    units: Unit[];
    taxGroups: TaxGroupOption[];
};

/**
 * Satuan yang boleh dipilih: yang aktif, ditambah satuan yang sudah dipilih
 * baris itu walau kini nonaktif (sama dengan validasi server).
 */
function unitOptions(units: Unit[], current: string | null): ChoiceOption[] {
    return units
        .filter((unit) => unit.is_active || unit.id === current)
        .map((unit) => ({ value: unit.id, label: unit.name }));
}

function useTaxGroupOptions(taxGroups: TaxGroupOption[]): ChoiceOption[] {
    const t = useTranslation();

    return taxGroups.map((group) => ({
        value: group.value,
        label: t('master_data.categories.form.tax_group_option', {
            group: group.value,
            years: group.years,
        }),
    }));
}

/**
 * Tombol Hapus di kiri bawah form kategori, dengan konfirmasi. Server yang
 * menolak kategori yang masih dipakai atau masih punya Sub-kategori (BR-09)
 * dan melaporkannya lewat pesan.
 */
function DiscardCategoryButton({
    id,
    name,
    onDone,
}: {
    id: string;
    name: string;
    onDone: () => void;
}) {
    const t = useTranslation();
    const [confirming, setConfirming] = useState(false);

    const discard = () =>
        router.delete(CategoryController.destroy().url, {
            data: { ids: [id] },
            preserveScroll: true,
            onSuccess: onDone,
        });

    return (
        <>
            <Button
                type="button"
                variant="outline"
                onClick={() => setConfirming(true)}
            >
                {t('master_data.categories.form.discard')}
            </Button>
            <AlertDialog open={confirming} onOpenChange={setConfirming}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            {t(
                                'master_data.categories.form.discard_confirm_title',
                                { name },
                            )}
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            {t('master_data.table.discard_confirm_body')}
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>
                            {t('master_data.table.cancel')}
                        </AlertDialogCancel>
                        <AlertDialogAction onClick={discard}>
                            {t('master_data.table.discard')}
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </>
    );
}

/**
 * SCR-L02 Form Kategori Induk (Figma halaman 3 "SCR-L02"). Seluruh kolom
 * yang diwariskan wajib diisi. Kode terkunci begitu terpakai aset (BR-03):
 * tetap dikirim lewat input tersembunyi supaya tidak dianggap kosong.
 */
export function ParentCategoryDialog({
    open,
    onOpenChange,
    category,
    units,
    taxGroups,
}: Choices & {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    category: ParentCategory | null;
}) {
    const t = useTranslation();
    const [unit, setUnit] = useState(category?.own.master_unit_id ?? '');
    const [taxGroup, setTaxGroup] = useState(
        category?.own.default_tax_group ?? '',
    );
    const locked = category?.code_locked ?? false;
    const taxGroupOptions = useTaxGroupOptions(taxGroups);

    return (
        <MasterEditDialog
            open={open}
            onOpenChange={onOpenChange}
            wide
            title={
                category
                    ? t('master_data.categories.form.edit_parent_title')
                    : t('master_data.categories.form.add_parent_title')
            }
            form={
                category
                    ? CategoryController.update.form(category.id)
                    : CategoryController.store.form()
            }
            extraAction={
                category && (
                    <DiscardCategoryButton
                        id={category.id}
                        name={category.name}
                        onDone={() => onOpenChange(false)}
                    />
                )
            }
        >
            {({ errors }) => (
                <>
                    <ScopeNotice scope="shared" />

                    <div className="grid gap-2">
                        <Label htmlFor="category-code">
                            {t('master_data.categories.form.code')}
                        </Label>
                        {locked && (
                            <input
                                type="hidden"
                                name="code"
                                value={category?.code}
                            />
                        )}
                        <Input
                            id="category-code"
                            name={locked ? undefined : 'code'}
                            defaultValue={category?.code ?? ''}
                            inputMode="numeric"
                            maxLength={3}
                            disabled={locked}
                            required
                            autoFocus={!category}
                        />
                        {locked && (
                            <p className="text-foreground/70 text-xs">
                                {t(
                                    'master_data.categories.form.code_locked_hint',
                                )}
                            </p>
                        )}
                        <InputError message={errors.code} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="category-name">
                            {t('master_data.categories.form.name')}
                        </Label>
                        <Input
                            id="category-name"
                            name="name"
                            defaultValue={category?.name ?? ''}
                            required
                        />
                        <InputError message={errors.name} />
                    </div>

                    <ChoiceField
                        name="master_unit_id"
                        label={t('master_data.categories.form.unit')}
                        value={unit}
                        onChange={setUnit}
                        options={unitOptions(
                            units,
                            category?.own.master_unit_id ?? null,
                        )}
                        placeholder={t(
                            'master_data.categories.form.unit_placeholder',
                        )}
                        error={errors.master_unit_id}
                    />

                    <BooleanField
                        name="requires_photo"
                        label={t('master_data.categories.form.requires_photo')}
                        defaultChecked={category?.own.requires_photo ?? false}
                    />

                    <div className="grid gap-2">
                        <Label htmlFor="category-life">
                            {t('master_data.categories.form.useful_life')}
                        </Label>
                        <Input
                            id="category-life"
                            name="default_useful_life_years"
                            type="number"
                            min={1}
                            max={100}
                            defaultValue={
                                category?.own.default_useful_life_years ?? ''
                            }
                            required
                        />
                        <InputError
                            message={errors.default_useful_life_years}
                        />
                    </div>

                    <ChoiceField
                        name="default_tax_group"
                        label={t('master_data.categories.form.tax_group')}
                        value={taxGroup}
                        onChange={setTaxGroup}
                        options={taxGroupOptions}
                        placeholder={t(
                            'master_data.categories.form.tax_group_placeholder',
                        )}
                        error={errors.default_tax_group}
                    />

                    <BooleanField
                        name="tax_group_reviewed"
                        label={t('master_data.categories.form.reviewed')}
                        defaultChecked={category?.tax_group_reviewed ?? false}
                    />

                    <BooleanField
                        name="needs_maintenance_schedule"
                        label={t('master_data.categories.form.maintenance')}
                        defaultChecked={
                            category?.own.needs_maintenance_schedule ?? false
                        }
                    />

                    {category && (
                        <BooleanField
                            name="is_active"
                            label={t('master_data.form.active')}
                            defaultChecked={category.is_active}
                        />
                    )}

                    <p className="text-foreground text-xs">
                        {t('master_data.categories.form.code_note')}
                    </p>
                </>
            )}
        </MasterEditDialog>
    );
}

/** Saklar tiga keadaan Sub-kategori: ikuti induk, Ya, Tidak. */
function toChoice(value: boolean | null): string {
    return value === null ? INHERIT : value ? '1' : '0';
}

function fromChoice(value: string): boolean | null {
    return value === INHERIT ? null : value === '1';
}

/**
 * SCR-L03 Form Sub-kategori (Figma halaman 3 "SCR-L03"). Setiap kolom yang
 * diwariskan boleh "Ikuti induk" (BR-174); panel di bawah menunjukkan nilai
 * yang akan berlaku untuk aset baru beserta asalnya, dihitung ulang setiap
 * kali isian berubah.
 */
export function SubcategoryDialog({
    open,
    onOpenChange,
    parent,
    subcategory,
    units,
    taxGroups,
}: Choices & {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    parent: ParentCategory;
    subcategory: CategoryRow | null;
}) {
    const t = useTranslation();
    const own = subcategory?.own;
    const [unit, setUnit] = useState(own?.master_unit_id ?? INHERIT);
    const [photo, setPhoto] = useState(toChoice(own?.requires_photo ?? null));
    const [life, setLife] = useState(
        own?.default_useful_life_years?.toString() ?? '',
    );
    const [taxGroup, setTaxGroup] = useState(own?.default_tax_group ?? INHERIT);
    const [maintenance, setMaintenance] = useState(
        toChoice(own?.needs_maintenance_schedule ?? null),
    );

    const yesNo = (value: boolean | null) =>
        value ? t('master_data.common.yes') : t('master_data.common.no');
    const years = (value: number | null) =>
        t('master_data.categories.years', { count: value ?? '-' });
    const inheritLabel = (value: string) =>
        t('master_data.categories.form.inherit_value', { value });
    const inherited = parent.effective;

    const taxGroupOptions = useTaxGroupOptions(taxGroups);
    const yesNoOptions: ChoiceOption[] = [
        { value: '1', label: t('master_data.common.yes') },
        { value: '0', label: t('master_data.common.no') },
    ];
    const withInherit = (options: ChoiceOption[], label: string) => [
        { value: INHERIT, label: inheritLabel(label) },
        ...options,
    ];
    const triStateFor = (parentValue: boolean | null) =>
        withInherit(yesNoOptions, yesNo(parentValue));

    const unitName =
        unit === INHERIT
            ? inherited.unit_name
            : (units.find((item) => item.id === unit)?.name ?? null);
    const lifeValue = life === '' ? null : Number(life);
    const photoValue = fromChoice(photo);
    const maintenanceValue = fromChoice(maintenance);

    const effectiveLines: [string, string, boolean][] = [
        [
            t('master_data.categories.form.unit'),
            unitName ?? '-',
            unit === INHERIT,
        ],
        [
            t('master_data.categories.form.requires_photo'),
            yesNo(photoValue ?? inherited.requires_photo),
            photoValue === null,
        ],
        [
            t('master_data.categories.columns.useful_life'),
            years(lifeValue ?? inherited.default_useful_life_years),
            lifeValue === null,
        ],
        [
            t('master_data.categories.columns.tax_group'),
            taxGroup === INHERIT
                ? (inherited.default_tax_group ?? '-')
                : taxGroup,
            taxGroup === INHERIT,
        ],
        [
            t('master_data.categories.form.maintenance'),
            yesNo(maintenanceValue ?? inherited.needs_maintenance_schedule),
            maintenanceValue === null,
        ],
    ];

    return (
        <MasterEditDialog
            open={open}
            onOpenChange={onOpenChange}
            wide
            title={
                subcategory
                    ? t('master_data.categories.form.edit_sub_title')
                    : t('master_data.categories.form.add_sub_title')
            }
            form={
                subcategory
                    ? CategoryController.updateSubcategory.form(subcategory.id)
                    : CategoryController.storeSubcategory.form(parent.id)
            }
            extraAction={
                subcategory && (
                    <DiscardCategoryButton
                        id={subcategory.id}
                        name={subcategory.name}
                        onDone={() => onOpenChange(false)}
                    />
                )
            }
        >
            {({ errors }) => (
                <>
                    <ScopeNotice scope="shared" />

                    <div className="grid gap-2">
                        <Label>{t('master_data.categories.form.parent')}</Label>
                        <p className="bg-surface text-foreground px-3 py-2 text-[13px]">
                            {parent.code} · {parent.name}
                        </p>
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="subcategory-name">
                            {t('master_data.categories.form.sub_name')}
                        </Label>
                        <Input
                            id="subcategory-name"
                            name="name"
                            defaultValue={subcategory?.name ?? ''}
                            required
                            autoFocus={!subcategory}
                        />
                        <InputError message={errors.name} />
                    </div>

                    <ChoiceField
                        name="master_unit_id"
                        label={t('master_data.categories.form.unit')}
                        value={unit}
                        onChange={setUnit}
                        options={withInherit(
                            unitOptions(units, own?.master_unit_id ?? null),
                            inherited.unit_name ?? '-',
                        )}
                        hint={t('master_data.categories.form.inherit_hint')}
                        error={errors.master_unit_id}
                    />

                    <ChoiceField
                        name="requires_photo"
                        label={t('master_data.categories.form.requires_photo')}
                        value={photo}
                        onChange={setPhoto}
                        options={triStateFor(inherited.requires_photo)}
                        error={errors.requires_photo}
                    />

                    <div className="grid gap-2">
                        <Label htmlFor="subcategory-life">
                            {t('master_data.categories.form.useful_life')}
                        </Label>
                        <Input
                            id="subcategory-life"
                            name="default_useful_life_years"
                            type="number"
                            min={1}
                            max={100}
                            value={life}
                            onChange={(event) => setLife(event.target.value)}
                            placeholder={inheritLabel(
                                years(inherited.default_useful_life_years),
                            )}
                        />
                        <InputError
                            message={errors.default_useful_life_years}
                        />
                    </div>

                    <ChoiceField
                        name="default_tax_group"
                        label={t('master_data.categories.form.tax_group')}
                        value={taxGroup}
                        onChange={setTaxGroup}
                        options={withInherit(
                            taxGroupOptions,
                            inherited.default_tax_group ?? '-',
                        )}
                        error={errors.default_tax_group}
                    />

                    <BooleanField
                        name="tax_group_reviewed"
                        label={t('master_data.categories.form.reviewed')}
                        defaultChecked={
                            subcategory?.tax_group_reviewed ?? false
                        }
                    />

                    <ChoiceField
                        name="needs_maintenance_schedule"
                        label={t('master_data.categories.form.maintenance')}
                        value={maintenance}
                        onChange={setMaintenance}
                        options={triStateFor(
                            inherited.needs_maintenance_schedule,
                        )}
                        error={errors.needs_maintenance_schedule}
                    />

                    {subcategory && (
                        <BooleanField
                            name="is_active"
                            label={t('master_data.form.active')}
                            defaultChecked={subcategory.is_active}
                        />
                    )}

                    <div
                        className="bg-surface text-foreground grid gap-1 px-3 py-2.5 text-xs"
                        aria-live="polite"
                    >
                        <p className="font-bold">
                            {t('master_data.categories.form.effective_title')}
                        </p>
                        {effectiveLines.map(([label, value, fromParent]) => (
                            <p key={label}>
                                {t(
                                    'master_data.categories.form.effective_line',
                                    {
                                        label,
                                        value,
                                        source: fromParent
                                            ? t(
                                                  'master_data.categories.form.from_parent',
                                              )
                                            : t(
                                                  'master_data.categories.form.from_self',
                                              ),
                                    },
                                )}
                            </p>
                        ))}
                    </div>

                    <p className="text-foreground text-xs">
                        {t('master_data.categories.form.effective_note')}
                    </p>
                </>
            )}
        </MasterEditDialog>
    );
}
