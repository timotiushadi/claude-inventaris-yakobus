import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import CategoryController from '@/actions/App/Http/Controllers/MasterData/CategoryController';
import CustomFieldController from '@/actions/App/Http/Controllers/MasterData/CustomFieldController';
import { WarningBanner } from '@/components/dashboard/warning-banner';
import type { CustomFieldRow } from '@/components/master-data/custom-field-dialog';
import { CustomFieldDialog } from '@/components/master-data/custom-field-dialog';
import type { MasterTableColumn } from '@/components/master-data/master-table';
import { MasterTable } from '@/components/master-data/master-table';
import { ScopeNotice } from '@/components/master-data/scope-notice';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useTranslation } from '@/lib/translations';
import { index as masterDataIndex } from '@/routes/master-data';

type PreviewField = {
    name: string;
    data_type: string;
    options: string[];
    is_required: boolean;
    source: 'parent' | 'sub';
};

type Props = {
    category: { id: string; label: string; level: number };
    categories: { id: string; label: string }[];
    fields: CustomFieldRow[];
    preview: PreviewField[];
    types: string[];
    nextOrder: number;
    usingFixtureData: boolean;
};

/**
 * SCR-L05 Custom Field per Kategori (FR-02), checkpoint 3.3b -- Figma
 * halaman 3 "SCR-L05" (+ keadaan kosong dan dialog). Admin saja.
 *
 * Tabel memuat field yang didefinisikan tepat di kategori terpilih;
 * pratinjau di bawahnya memperlihatkan gabungan Induk + Sub-kategori seperti
 * yang akan tampil di form aset (Induk lebih dulu, definisi Sub-kategori
 * mengungguli yang bernama sama, 3.3-C1).
 */
export default function CustomFields({
    category,
    categories,
    fields,
    preview,
    types,
    nextOrder,
    usingFixtureData,
}: Props) {
    const t = useTranslation();
    const [editing, setEditing] = useState<CustomFieldRow | 'new' | null>(null);

    const typeLabel = (field: { data_type: string; options: string[] }) =>
        field.data_type === 'choice'
            ? t('master_data.custom_fields.choice_summary', {
                  options: field.options.join(' / '),
              })
            : t(`master_data.custom_fields.types.${field.data_type}`);

    const columns: MasterTableColumn<CustomFieldRow>[] = [
        {
            key: 'name',
            header: t('master_data.custom_fields.columns.name'),
            sortValue: (field) => field.name,
            cell: (field) =>
                field.is_active
                    ? field.name
                    : `${field.name} ${t('master_data.categories.inactive_mark')}`,
        },
        {
            key: 'type',
            header: t('master_data.custom_fields.columns.type'),
            sortValue: (field) => field.data_type,
            cell: typeLabel,
        },
        {
            key: 'required',
            header: t('master_data.custom_fields.columns.required'),
            sortValue: (field) => (field.is_required ? 0 : 1),
            cell: (field) =>
                field.is_required
                    ? t('master_data.common.yes')
                    : t('master_data.common.no'),
        },
        {
            key: 'order',
            header: t('master_data.custom_fields.columns.order'),
            sortValue: (field) => field.sort_order,
            cell: (field) => field.sort_order,
        },
        {
            key: 'usage',
            header: t('master_data.custom_fields.columns.usage'),
            sortValue: (field) => field.usage,
            cell: (field) => field.usage,
        },
    ];

    const discard = (ids: string[]) =>
        router.delete(CustomFieldController.destroy().url, {
            data: { ids },
            preserveScroll: true,
        });

    const current = editing === 'new' ? null : editing;

    return (
        <>
            <Head title={t('master_data.custom_fields.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                {usingFixtureData && (
                    <WarningBanner>
                        {t('master_data.fixture_notice')}
                    </WarningBanner>
                )}

                <div className="flex flex-col gap-1">
                    <h1 className="text-h5 text-foreground font-extrabold">
                        {t('master_data.custom_fields.title')}
                    </h1>
                    <p className="text-foreground text-[13px]">
                        {t('master_data.custom_fields.subtitle')}
                    </p>
                </div>

                <ScopeNotice scope="shared" />

                <div className="flex flex-wrap items-center gap-3">
                    <span className="text-foreground text-[13px] font-bold">
                        {t('master_data.custom_fields.category')}
                    </span>
                    <Select
                        value={category.id}
                        onValueChange={(id) =>
                            router.get(CustomFieldController.index(id).url)
                        }
                    >
                        <SelectTrigger
                            className="w-full sm:w-96"
                            aria-label={t('master_data.custom_fields.category')}
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {categories.map((item) => (
                                <SelectItem key={item.id} value={item.id}>
                                    {item.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>

                {fields.length === 0 ? (
                    <div className="flex flex-col items-start gap-3">
                        <div className="bg-surface text-foreground flex w-full flex-col gap-1 px-3 py-2.5 text-xs">
                            <p className="font-bold">
                                {t('master_data.custom_fields.empty_title')}
                            </p>
                            <p>{t('master_data.custom_fields.empty_body')}</p>
                        </div>
                        <Button type="button" onClick={() => setEditing('new')}>
                            {t('master_data.custom_fields.add')}
                        </Button>
                    </div>
                ) : (
                    <MasterTable
                        rows={fields}
                        columns={columns}
                        searchText={(field) => field.name}
                        searchPlaceholder={t(
                            'master_data.custom_fields.search',
                        )}
                        rowLabel={(field) => field.name}
                        onDiscard={discard}
                        onEdit={setEditing}
                        action={
                            <Button
                                type="button"
                                onClick={() => setEditing('new')}
                            >
                                {t('master_data.custom_fields.add')}
                            </Button>
                        }
                    />
                )}

                <section
                    aria-label={t('master_data.custom_fields.preview_title')}
                    className="bg-surface flex flex-col gap-3 px-3 py-3"
                >
                    <h2 className="text-foreground text-xs font-bold">
                        {t('master_data.custom_fields.preview_title')}
                    </h2>
                    {preview.length === 0 ? (
                        <p className="text-foreground text-xs">
                            {t('master_data.custom_fields.preview_empty')}
                        </p>
                    ) : (
                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            {preview.map((field) => (
                                <div
                                    key={field.name}
                                    className="flex flex-col gap-1"
                                >
                                    <span className="text-foreground text-xs font-bold">
                                        {field.name}
                                        {field.is_required &&
                                            ` ${t('master_data.custom_fields.preview_required_mark')}`}
                                        {field.source === 'parent' &&
                                            category.level === 2 &&
                                            ` ${t('master_data.custom_fields.preview_from_parent')}`}
                                    </span>
                                    <span className="border-divider bg-background text-foreground border px-2.5 py-2 text-[13px]">
                                        {typeLabel(field)}
                                    </span>
                                </div>
                            ))}
                        </div>
                    )}
                </section>

                <p className="text-foreground text-xs">
                    {t('master_data.custom_fields.footer')}
                </p>

                <div>
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() =>
                            router.get(CategoryController.index().url)
                        }
                    >
                        {t('master_data.custom_fields.back')}
                    </Button>
                </div>
            </div>

            {editing !== null && (
                <CustomFieldDialog
                    key={current?.id ?? `new-${category.id}`}
                    open
                    onOpenChange={(open) => !open && setEditing(null)}
                    category={category}
                    field={current}
                    types={types}
                    nextOrder={nextOrder}
                />
            )}
        </>
    );
}

CustomFields.layout = {
    breadcrumbs: [
        { title: 'Master Data', href: masterDataIndex() },
        { title: 'Kategori', href: CategoryController.index() },
        { title: 'Custom Field', href: CategoryController.index() },
    ],
};
