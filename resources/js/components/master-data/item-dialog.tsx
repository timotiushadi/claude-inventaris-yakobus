import type { Page } from '@inertiajs/core';
import { TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import ItemController from '@/actions/App/Http/Controllers/MasterData/ItemController';
import InputError from '@/components/input-error';
import { BooleanField } from '@/components/master-data/boolean-field';
import type {
    CategoryRow,
    ItemRow,
    ParentCategory,
} from '@/components/master-data/category-dialogs';
import { DiscardRowButton } from '@/components/master-data/discard-row-button';
import { MasterEditDialog } from '@/components/master-data/master-edit-dialog';
import { ScopeNotice } from '@/components/master-data/scope-notice';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/lib/translations';

/** Peringatan lunak dari server (BR-178, keputusan 3.3b-B). */
export type ItemWarnings = {
    /** Nama yang diperiksa, sesudah spasi dirapikan server. */
    name: string;
    similar: { name: string; path: string }[];
    keywords: string[];
};

/** Rapikan spasi seperti server, supaya nama yang sama dikenali. */
function tidy(name: string): string {
    return name.trim().replace(/\s+/g, ' ');
}

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    parent: ParentCategory;
    subcategory: CategoryRow;
    item: ItemRow | null;
    /** Admin: boleh menonaktifkan dan menghapus (3.3b-A). */
    canManage: boolean;
};

/**
 * SCR-L04 Form Jenis Barang (Figma halaman 3 "SCR-L04"). Sub-kategori
 * tampil tetap: Jenis Barang tidak dapat pindah. Nama yang persis sama
 * ditolak server; nama mirip atau cocok kata kunci habis pakai hanya
 * memunculkan panel peringatan -- pengiriman pertama tidak menyimpan
 * apa pun, lalu tombol berubah jadi "Tetap simpan" dan mengirim ulang
 * nama yang sama sebagai konfirmasi. Mengubah nama membatalkan konfirmasi.
 */
export function ItemDialog({
    open,
    onOpenChange,
    parent,
    subcategory,
    item,
    canManage,
}: Props) {
    const t = useTranslation();
    const [name, setName] = useState(item?.name ?? '');
    const [warnings, setWarnings] = useState<ItemWarnings | null>(null);

    const confirming = warnings !== null && warnings.name === tidy(name);

    const onSaved = (page: Page): boolean | void => {
        const flashed = (page.flash as { item_warnings?: ItemWarnings })
            .item_warnings;

        if (flashed) {
            setWarnings(flashed);

            return false;
        }
    };

    const yesNo = (value: boolean | null) =>
        value ? t('master_data.common.yes') : t('master_data.common.no');
    const source = (inherited: boolean) =>
        inherited
            ? t('master_data.categories.form.from_parent')
            : t('master_data.categories.form.from_sub');
    const effective = subcategory.effective;
    const effectiveLines: [string, string, boolean][] = [
        [
            t('master_data.categories.form.unit'),
            effective.unit_name ?? '-',
            subcategory.inherited.master_unit_id,
        ],
        [
            t('master_data.categories.form.requires_photo'),
            yesNo(effective.requires_photo),
            subcategory.inherited.requires_photo,
        ],
        [
            t('master_data.categories.form.useful_life'),
            t('master_data.categories.years', {
                count: effective.default_useful_life_years ?? '-',
            }),
            subcategory.inherited.default_useful_life_years,
        ],
        [
            t('master_data.categories.form.tax_group'),
            effective.default_tax_group ?? '-',
            subcategory.inherited.default_tax_group,
        ],
    ];

    return (
        <MasterEditDialog
            open={open}
            onOpenChange={onOpenChange}
            wide
            title={
                item
                    ? t('master_data.items.edit_title')
                    : t('master_data.items.add_title')
            }
            form={
                item
                    ? ItemController.update.form(item.id)
                    : ItemController.store.form(subcategory.id)
            }
            submitLabel={
                confirming ? t('master_data.items.save_anyway') : undefined
            }
            onSaved={onSaved}
            extraAction={
                item &&
                canManage && (
                    <DiscardRowButton
                        url={ItemController.destroy().url}
                        id={item.id}
                        name={item.name}
                        onDone={() => onOpenChange(false)}
                    />
                )
            }
        >
            {({ errors }) => (
                <>
                    <ScopeNotice scope="tenant" />

                    <div className="grid gap-2">
                        <Label htmlFor="item-category">
                            {t('master_data.items.category')}
                        </Label>
                        <Input
                            id="item-category"
                            value={`${parent.code} · ${parent.name} › ${subcategory.name}`}
                            disabled
                        />
                        {item && (
                            <p className="text-foreground/70 text-xs">
                                {t('master_data.items.category_fixed_hint')}
                            </p>
                        )}
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="item-name">
                            {t('master_data.items.name')}
                        </Label>
                        <Input
                            id="item-name"
                            name="name"
                            value={name}
                            onChange={(event) => setName(event.target.value)}
                            maxLength={100}
                            required
                            autoFocus
                        />
                        <InputError message={errors.name} />
                    </div>

                    {confirming && warnings && (
                        <div
                            role="alert"
                            className="border-warning-600 bg-warning-200 text-warning-800 dark:border-warning-500 dark:bg-warning-900 dark:text-warning-200 flex gap-2 border-y-2 px-3 py-2.5 text-[13px]"
                        >
                            <input
                                type="hidden"
                                name="confirm_name"
                                value={warnings.name}
                            />
                            <TriangleAlert
                                className="mt-0.5 size-4 shrink-0"
                                aria-hidden="true"
                            />
                            <div className="flex flex-col gap-1">
                                <p className="font-extrabold">
                                    {t('master_data.items.warning_title')}
                                </p>
                                {warnings.similar.map((other) => (
                                    <p key={`${other.path}/${other.name}`}>
                                        {t(
                                            'master_data.items.warning_similar',
                                            {
                                                name: other.name,
                                                path: other.path,
                                            },
                                        )}
                                    </p>
                                ))}
                                {warnings.keywords.map((keyword) => (
                                    <p key={keyword}>
                                        {t(
                                            'master_data.items.warning_keyword',
                                            { keyword },
                                        )}
                                    </p>
                                ))}
                                <p>{t('master_data.items.warning_note')}</p>
                            </div>
                        </div>
                    )}

                    <div className="bg-surface text-foreground flex flex-col gap-1 px-3 py-2.5 text-xs">
                        <p className="font-bold">
                            {t('master_data.items.effective_title')}
                        </p>
                        {effectiveLines.map(([label, value, inherited]) => (
                            <p key={label}>
                                {t(
                                    'master_data.categories.form.effective_line',
                                    {
                                        label,
                                        value,
                                        source: source(inherited),
                                    },
                                )}
                            </p>
                        ))}
                    </div>

                    {item && canManage && (
                        <BooleanField
                            name="is_active"
                            label={t('master_data.form.active')}
                            defaultChecked={item.is_active}
                        />
                    )}

                    <p className="text-foreground text-xs">
                        {t('master_data.items.name_hint')}
                    </p>
                </>
            )}
        </MasterEditDialog>
    );
}
