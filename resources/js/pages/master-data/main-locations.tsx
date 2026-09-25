import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import MainLocationController from '@/actions/App/Http/Controllers/MasterData/MainLocationController';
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

type MainLocation = {
    id: string;
    code: string;
    name: string;
    is_active: boolean;
    is_unknown_placeholder: boolean;
    room_count: number;
    usage: number;
};

type Props = {
    mainLocations: MainLocation[];
    usingFixtureData: boolean;
};

/**
 * SCR-L15 Master Lokasi Utama (FR-03, BR-162), checkpoint 3.6. Layar Admin
 * saja; rutenya digerbangi `can:master.other.manage`. Baris kode 99 "Tidak
 * Diketahui" (BR-159) tidak dapat diubah/dihapus lewat layar ini.
 */
export default function MainLocations({
    mainLocations,
    usingFixtureData,
}: Props) {
    const t = useTranslation();
    const [editing, setEditing] = useState<MainLocation | 'new' | null>(null);

    const columns: MasterTableColumn<MainLocation>[] = [
        {
            key: 'code',
            header: t('master_data.main_locations.code'),
            sortValue: (location) => location.code,
            cell: (location) => location.code,
        },
        {
            key: 'name',
            header: t('master_data.main_locations.name'),
            sortValue: (location) => location.name,
            cell: (location) => location.name,
        },
        {
            key: 'status',
            header: t('master_data.main_locations.status'),
            sortValue: (location) => (location.is_active ? 0 : 1),
            cell: (location) =>
                location.is_active
                    ? t('master_data.common.active')
                    : t('master_data.common.inactive'),
        },
        {
            key: 'room_count',
            header: t('master_data.main_locations.room_count'),
            sortValue: (location) => location.room_count,
            cell: (location) => location.room_count,
        },
        {
            key: 'usage',
            header: t('master_data.main_locations.usage'),
            sortValue: (location) => location.usage,
            cell: (location) => location.usage,
        },
    ];

    const discard = (ids: string[]) =>
        router.delete(MainLocationController.destroy().url, {
            data: { ids },
            preserveScroll: true,
        });

    const current = editing === 'new' ? null : editing;

    return (
        <>
            <Head title={t('master_data.main_locations.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                {usingFixtureData && (
                    <WarningBanner>
                        {t('master_data.fixture_notice')}
                    </WarningBanner>
                )}

                <div className="flex flex-col gap-1">
                    <h1 className="text-h5 text-foreground font-extrabold">
                        {t('master_data.main_locations.title')}
                    </h1>
                    <p className="text-foreground text-[13px]">
                        {t('master_data.main_locations.subtitle')}
                    </p>
                </div>

                <ScopeNotice scope="tenant" />

                <MasterTable
                    rows={mainLocations}
                    columns={columns}
                    searchText={(location) =>
                        `${location.code} ${location.name}`
                    }
                    searchPlaceholder={t('master_data.main_locations.search')}
                    rowLabel={(location) => location.name}
                    onDiscard={discard}
                    onEdit={setEditing}
                    action={
                        <Button type="button" onClick={() => setEditing('new')}>
                            {t('master_data.main_locations.add')}
                        </Button>
                    }
                />

                <p className="text-foreground text-xs">
                    {t('master_data.main_locations.unknown_placeholder_note')}
                </p>
            </div>

            <MasterEditDialog
                key={current?.id ?? 'new'}
                open={editing !== null}
                onOpenChange={(open) => !open && setEditing(null)}
                title={
                    current
                        ? t('master_data.main_locations.edit_title')
                        : t('master_data.main_locations.add_title')
                }
                form={
                    current
                        ? MainLocationController.update.form(current.id)
                        : MainLocationController.store.form()
                }
            >
                {({ errors }) => (
                    <>
                        <div className="grid gap-2">
                            <Label htmlFor="main-location-code">
                                {t('master_data.main_locations.code')}
                            </Label>
                            <Input
                                id="main-location-code"
                                name="code"
                                defaultValue={current?.code ?? ''}
                                maxLength={2}
                                required
                                autoFocus
                            />
                            <p className="text-foreground text-xs">
                                {t('master_data.main_locations.code_hint')}
                            </p>
                            <InputError message={errors.code} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="main-location-name">
                                {t('master_data.main_locations.name')}
                            </Label>
                            <Input
                                id="main-location-name"
                                name="name"
                                defaultValue={current?.name ?? ''}
                                maxLength={64}
                                required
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

MainLocations.layout = {
    breadcrumbs: [
        { title: 'Master Data', href: masterDataIndex() },
        { title: 'Lokasi Utama', href: MainLocationController.index() },
    ],
};
