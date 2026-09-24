import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import ConsumableKeywordController from '@/actions/App/Http/Controllers/MasterData/ConsumableKeywordController';
import InputError from '@/components/input-error';
import { BooleanField } from '@/components/master-data/boolean-field';
import { MasterEditDialog } from '@/components/master-data/master-edit-dialog';
import type { MasterTableColumn } from '@/components/master-data/master-table';
import { MasterTable } from '@/components/master-data/master-table';
import { ScopeNotice } from '@/components/master-data/scope-notice';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/lib/translations';
import { index as masterDataIndex } from '@/routes/master-data';

type Keyword = {
    id: string;
    keyword: string;
    is_active: boolean;
};

type Props = {
    keywords: Keyword[];
};

/**
 * SCR-L13 Master Kata Kunci Barang Habis Pakai (BR-16, BR-178),
 * checkpoint 3.2 -- Figma halaman 3 "SCR-L13" + dialog tambah/ubah. Satu
 * daftar untuk seluruh tenant (keputusan 3.2-B1). Layar Admin saja.
 */
export default function ConsumableKeywords({ keywords }: Props) {
    const t = useTranslation();
    const [editing, setEditing] = useState<Keyword | 'new' | null>(null);

    const columns: MasterTableColumn<Keyword>[] = [
        {
            key: 'name',
            header: t('master_data.consumable_keywords.keyword'),
            sortValue: (keyword) => keyword.keyword,
            cell: (keyword) => keyword.keyword,
        },
        {
            key: 'status',
            header: t('master_data.consumable_keywords.status'),
            sortValue: (keyword) => (keyword.is_active ? 0 : 1),
            cell: (keyword) =>
                keyword.is_active
                    ? t('master_data.common.active')
                    : t('master_data.common.inactive'),
        },
    ];

    const discard = (ids: string[]) =>
        router.delete(ConsumableKeywordController.destroy().url, {
            data: { ids },
            preserveScroll: true,
        });

    const current = editing === 'new' ? null : editing;

    return (
        <>
            <Head title={t('master_data.consumable_keywords.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div className="flex flex-col gap-1">
                    <h1 className="text-h5 text-foreground font-extrabold">
                        {t('master_data.consumable_keywords.title')}
                    </h1>
                    <p className="text-foreground text-[13px]">
                        {t('master_data.consumable_keywords.subtitle')}
                    </p>
                </div>

                <ScopeNotice scope="shared" />

                <MasterTable
                    rows={keywords}
                    columns={columns}
                    searchText={(keyword) => keyword.keyword}
                    searchPlaceholder={t(
                        'master_data.consumable_keywords.search',
                    )}
                    rowLabel={(keyword) => keyword.keyword}
                    onDiscard={discard}
                    onEdit={setEditing}
                    action={
                        <Button type="button" onClick={() => setEditing('new')}>
                            {t('master_data.consumable_keywords.add')}
                        </Button>
                    }
                />

                <p className="text-foreground text-xs">
                    {t('master_data.consumable_keywords.warning_only')}
                </p>
            </div>

            <MasterEditDialog
                key={current?.id ?? 'new'}
                open={editing !== null}
                onOpenChange={(open) => !open && setEditing(null)}
                title={
                    current
                        ? t('master_data.consumable_keywords.edit_title')
                        : t('master_data.consumable_keywords.add_title')
                }
                form={
                    current
                        ? ConsumableKeywordController.update.form(current.id)
                        : ConsumableKeywordController.store.form()
                }
            >
                {({ errors }) => (
                    <>
                        <div className="grid gap-2">
                            <Label htmlFor="keyword-name">
                                {t('master_data.consumable_keywords.keyword')}
                            </Label>
                            <Input
                                id="keyword-name"
                                name="keyword"
                                defaultValue={current?.keyword ?? ''}
                                required
                                autoFocus
                            />
                            <InputError message={errors.keyword} />
                        </div>
                        {current && (
                            <div className="grid gap-1">
                                <BooleanField
                                    name="is_active"
                                    label={t('master_data.form.active')}
                                    defaultChecked={current.is_active}
                                />
                                <p className="text-foreground text-xs">
                                    {t('master_data.form.active_hint')}
                                </p>
                            </div>
                        )}
                    </>
                )}
            </MasterEditDialog>
        </>
    );
}

ConsumableKeywords.layout = {
    breadcrumbs: [
        { title: 'Master Data', href: masterDataIndex() },
        {
            title: 'Kata Kunci Barang Habis Pakai',
            href: ConsumableKeywordController.index(),
        },
    ],
};
