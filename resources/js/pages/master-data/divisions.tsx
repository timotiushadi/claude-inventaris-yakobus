import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import DivisionController from '@/actions/App/Http/Controllers/MasterData/DivisionController';
import { WarningBanner } from '@/components/dashboard/warning-banner';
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

type Division = {
    id: string;
    name: string;
    is_active: boolean;
    usage: number;
};

type Props = {
    divisions: Division[];
    usingFixtureData: boolean;
};

/**
 * SCR-L14 Master Divisi Pengelola (BR-62), checkpoint 3.4 -- Figma halaman 3
 * "SCR-L14" + dialog tambah/ubah. Layar Admin saja; rutenya sendiri
 * digerbangi `can:master.other.manage`. Daftar milik tenant aktif.
 */
export default function Divisions({ divisions, usingFixtureData }: Props) {
    const t = useTranslation();
    const [editing, setEditing] = useState<Division | 'new' | null>(null);

    const columns: MasterTableColumn<Division>[] = [
        {
            key: 'name',
            header: t('master_data.divisions.name'),
            sortValue: (division) => division.name,
            cell: (division) => division.name,
        },
        {
            key: 'status',
            header: t('master_data.divisions.status'),
            sortValue: (division) => (division.is_active ? 0 : 1),
            cell: (division) =>
                division.is_active
                    ? t('master_data.common.active')
                    : t('master_data.common.inactive'),
        },
        {
            key: 'usage',
            header: t('master_data.divisions.usage'),
            sortValue: (division) => division.usage,
            cell: (division) => division.usage,
        },
    ];

    const discard = (ids: string[]) =>
        router.delete(DivisionController.destroy().url, {
            data: { ids },
            preserveScroll: true,
        });

    const current = editing === 'new' ? null : editing;

    return (
        <>
            <Head title={t('master_data.divisions.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                {usingFixtureData && (
                    <WarningBanner>
                        {t('master_data.fixture_notice')}
                    </WarningBanner>
                )}

                <div className="flex flex-col gap-1">
                    <h1 className="text-h5 text-foreground font-extrabold">
                        {t('master_data.divisions.title')}
                    </h1>
                    <p className="text-foreground text-[13px]">
                        {t('master_data.divisions.subtitle')}
                    </p>
                </div>

                <ScopeNotice scope="tenant" />

                <MasterTable
                    rows={divisions}
                    columns={columns}
                    searchText={(division) => division.name}
                    searchPlaceholder={t('master_data.divisions.search')}
                    rowLabel={(division) => division.name}
                    onDiscard={discard}
                    onEdit={setEditing}
                    action={
                        <Button type="button" onClick={() => setEditing('new')}>
                            {t('master_data.divisions.add')}
                        </Button>
                    }
                />

                <p className="text-foreground text-xs">
                    {t('master_data.divisions.note')}
                </p>
            </div>

            <MasterEditDialog
                key={current?.id ?? 'new'}
                open={editing !== null}
                onOpenChange={(open) => !open && setEditing(null)}
                title={
                    current
                        ? t('master_data.divisions.edit_title')
                        : t('master_data.divisions.add_title')
                }
                form={
                    current
                        ? DivisionController.update.form(current.id)
                        : DivisionController.store.form()
                }
            >
                {({ errors }) => (
                    <>
                        <div className="grid gap-2">
                            <Label htmlFor="division-name">
                                {t('master_data.divisions.name')}
                            </Label>
                            <Input
                                id="division-name"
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

Divisions.layout = {
    breadcrumbs: [
        { title: 'Master Data', href: masterDataIndex() },
        { title: 'Divisi Pengelola', href: DivisionController.index() },
    ],
};
