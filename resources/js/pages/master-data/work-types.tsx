import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import WorkTypeController from '@/actions/App/Http/Controllers/MasterData/WorkTypeController';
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

type WorkType = {
    id: string;
    name: string;
    is_active: boolean;
    usage: number;
};

type Props = {
    work_types: WorkType[];
};

/**
 * SCR-L16 Master Jenis Pekerjaan (BR-06), checkpoint 6.2b. Belum ada frame
 * Figma untuk layar ini (utang desain, ROADMAP §6); tata letaknya mengikuti
 * layar master Divisi. Layar Admin saja; rutenya sendiri digerbangi
 * `can:master.other.manage`. Daftar milik tenant aktif.
 */
export default function WorkTypes({ work_types }: Props) {
    const t = useTranslation();
    const [editing, setEditing] = useState<WorkType | 'new' | null>(null);

    const columns: MasterTableColumn<WorkType>[] = [
        {
            key: 'name',
            header: t('master_data.work_types.name'),
            sortValue: (workType) => workType.name,
            cell: (workType) => workType.name,
        },
        {
            key: 'status',
            header: t('master_data.work_types.status'),
            sortValue: (workType) => (workType.is_active ? 0 : 1),
            cell: (workType) =>
                workType.is_active
                    ? t('master_data.common.active')
                    : t('master_data.common.inactive'),
        },
        {
            key: 'usage',
            header: t('master_data.work_types.usage'),
            sortValue: (workType) => workType.usage,
            cell: (workType) => workType.usage,
        },
    ];

    const discard = (ids: string[]) =>
        router.delete(WorkTypeController.destroy().url, {
            data: { ids },
            preserveScroll: true,
        });

    const current = editing === 'new' ? null : editing;

    return (
        <>
            <Head title={t('master_data.work_types.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div className="flex flex-col gap-1">
                    <h1 className="text-h5 text-foreground font-extrabold">
                        {t('master_data.work_types.title')}
                    </h1>
                    <p className="text-foreground text-[13px]">
                        {t('master_data.work_types.subtitle')}
                    </p>
                </div>

                <ScopeNotice scope="tenant" />

                <MasterTable
                    rows={work_types}
                    columns={columns}
                    searchText={(workType) => workType.name}
                    searchPlaceholder={t('master_data.work_types.search')}
                    rowLabel={(workType) => workType.name}
                    onDiscard={discard}
                    onEdit={setEditing}
                    action={
                        <Button type="button" onClick={() => setEditing('new')}>
                            {t('master_data.work_types.add')}
                        </Button>
                    }
                />

                <p className="text-foreground text-xs">
                    {t('master_data.work_types.note')}
                </p>
            </div>

            <MasterEditDialog
                key={current?.id ?? 'new'}
                open={editing !== null}
                onOpenChange={(open) => !open && setEditing(null)}
                title={
                    current
                        ? t('master_data.work_types.edit_title')
                        : t('master_data.work_types.add_title')
                }
                form={
                    current
                        ? WorkTypeController.update.form(current.id)
                        : WorkTypeController.store.form()
                }
            >
                {({ errors }) => (
                    <>
                        <div className="grid gap-2">
                            <Label htmlFor="work-type-name">
                                {t('master_data.work_types.name')}
                            </Label>
                            <Input
                                id="work-type-name"
                                name="name"
                                defaultValue={current?.name ?? ''}
                                required
                                autoFocus
                            />
                            <InputError message={errors.name} />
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

WorkTypes.layout = {
    breadcrumbs: [
        { titleKey: 'master_data.title', href: masterDataIndex() },
        {
            titleKey: 'master_data.entries.work_types',
            href: WorkTypeController.index(),
        },
    ],
};
