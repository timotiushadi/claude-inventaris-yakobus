import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import UnitController from '@/actions/App/Http/Controllers/MasterData/UnitController';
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

type Unit = {
    id: string;
    name: string;
    is_active: boolean;
    usage: number;
};

type Props = {
    units: Unit[];
    usingFixtureData: boolean;
};

/**
 * SCR-L06 Master Satuan Hitung (BR-177, DD-51), checkpoint 3.2 -- Figma
 * halaman 3 "SCR-L06" + dialog tambah/ubah. Layar Admin saja; rutenya
 * sendiri digerbangi `can:master.other.manage`.
 */
export default function Units({ units, usingFixtureData }: Props) {
    const t = useTranslation();
    const [editing, setEditing] = useState<Unit | 'new' | null>(null);

    const columns: MasterTableColumn<Unit>[] = [
        {
            key: 'name',
            header: t('master_data.units.name'),
            sortValue: (unit) => unit.name,
            cell: (unit) => unit.name,
        },
        {
            key: 'status',
            header: t('master_data.units.status'),
            sortValue: (unit) => (unit.is_active ? 0 : 1),
            cell: (unit) =>
                unit.is_active
                    ? t('master_data.common.active')
                    : t('master_data.common.inactive'),
        },
        {
            key: 'usage',
            header: t('master_data.units.usage'),
            sortValue: (unit) => unit.usage,
            cell: (unit) => unit.usage,
        },
    ];

    const discard = (ids: string[]) =>
        router.delete(UnitController.destroy().url, {
            data: { ids },
            preserveScroll: true,
        });

    const current = editing === 'new' ? null : editing;

    return (
        <>
            <Head title={t('master_data.units.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                {usingFixtureData && (
                    <WarningBanner>
                        {t('master_data.fixture_notice')}
                    </WarningBanner>
                )}

                <div className="flex flex-col gap-1">
                    <h1 className="text-h5 text-foreground font-extrabold">
                        {t('master_data.units.title')}
                    </h1>
                    <p className="text-foreground text-[13px]">
                        {t('master_data.units.subtitle')}
                    </p>
                </div>

                <ScopeNotice scope="shared" />

                <MasterTable
                    rows={units}
                    columns={columns}
                    searchText={(unit) => unit.name}
                    searchPlaceholder={t('master_data.units.search')}
                    rowLabel={(unit) => unit.name}
                    onDiscard={discard}
                    onEdit={setEditing}
                    action={
                        <Button type="button" onClick={() => setEditing('new')}>
                            {t('master_data.units.add')}
                        </Button>
                    }
                />

                <p className="text-foreground text-xs">
                    {t('master_data.units.closed_list')}
                </p>
            </div>

            <MasterEditDialog
                key={current?.id ?? 'new'}
                open={editing !== null}
                onOpenChange={(open) => !open && setEditing(null)}
                title={
                    current
                        ? t('master_data.units.edit_title')
                        : t('master_data.units.add_title')
                }
                form={
                    current
                        ? UnitController.update.form(current.id)
                        : UnitController.store.form()
                }
            >
                {({ errors }) => (
                    <>
                        <div className="grid gap-2">
                            <Label htmlFor="unit-name">
                                {t('master_data.units.name')}
                            </Label>
                            <Input
                                id="unit-name"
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

Units.layout = {
    breadcrumbs: [
        { title: 'Master Data', href: masterDataIndex() },
        { title: 'Satuan Hitung', href: UnitController.index() },
    ],
};
