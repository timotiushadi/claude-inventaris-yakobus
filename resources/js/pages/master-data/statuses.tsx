import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import StatusController from '@/actions/App/Http/Controllers/MasterData/StatusController';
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

const FLAGS = [
    'dihitung_aset_aktif',
    'wajib_diaudit',
    'mengunci_transaksi',
] as const;

type Flag = (typeof FLAGS)[number];

type Status = {
    id: string;
    name: string;
    is_system: boolean;
    is_active: boolean;
    usage: number;
} & Record<Flag, boolean>;

type Props = {
    statuses: Status[];
    canManage: boolean;
    usingFixtureData: boolean;
};

/**
 * SCR-L07 Master Status Aset (FR-20, BR-164, BR-165; PRD-02), checkpoint
 * 3.2 -- Figma halaman 3 "SCR-L07" + dialog tambah/ubah status.
 *
 * `canManage` dari server: Inventaris, Sarpras, dan Auditor melihat layar
 * tanpa tombol ubah (UI Blueprint §7 "L"). Status bawaan tidak dapat dipilih
 * untuk dihapus, dan penandanya terkunci di dialog (keputusan 3.2-D1).
 */
export default function Statuses({
    statuses,
    canManage,
    usingFixtureData,
}: Props) {
    const t = useTranslation();
    const [editing, setEditing] = useState<Status | 'new' | null>(null);
    const yesNo = (value: boolean) =>
        value ? t('master_data.common.yes') : t('master_data.common.no');

    const columns: MasterTableColumn<Status>[] = [
        {
            key: 'name',
            header: t('master_data.statuses.name'),
            sortValue: (status) => status.name,
            cell: (status) => status.name,
        },
        {
            key: 'kind',
            header: t('master_data.statuses.kind'),
            sortValue: (status) => (status.is_system ? 0 : 1),
            cell: (status) =>
                status.is_system
                    ? t('master_data.statuses.system')
                    : t('master_data.statuses.custom'),
        },
        ...FLAGS.map((flag): MasterTableColumn<Status> => ({
            key: flag,
            header: t(`master_data.statuses.flags.${flag}`),
            sortValue: (status) => (status[flag] ? 0 : 1),
            cell: (status) => yesNo(status[flag]),
        })),
        {
            key: 'usage',
            header: t('master_data.statuses.usage'),
            sortValue: (status) => status.usage,
            cell: (status) => status.usage,
        },
    ];

    const discard = (ids: string[]) =>
        router.delete(StatusController.destroy().url, {
            data: { ids },
            preserveScroll: true,
        });

    const current = editing === 'new' ? null : editing;
    const locked = current?.is_system ?? false;

    return (
        <>
            <Head title={t('master_data.statuses.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                {usingFixtureData && (
                    <WarningBanner>
                        {t('master_data.fixture_notice')}
                    </WarningBanner>
                )}

                <div className="flex flex-col gap-1">
                    <h1 className="text-h5 text-foreground font-extrabold">
                        {t('master_data.statuses.title')}
                    </h1>
                    <p className="text-foreground text-[13px]">
                        {t('master_data.statuses.subtitle')}
                    </p>
                </div>

                <ScopeNotice scope="shared" />

                <MasterTable
                    rows={statuses}
                    columns={columns}
                    searchText={(status) => status.name}
                    searchPlaceholder={t('master_data.statuses.search')}
                    rowLabel={(status) => status.name}
                    onDiscard={canManage ? discard : undefined}
                    isRowSelectable={(status) => !status.is_system}
                    onEdit={canManage ? setEditing : undefined}
                    action={
                        canManage && (
                            <Button
                                type="button"
                                onClick={() => setEditing('new')}
                            >
                                {t('master_data.statuses.add')}
                            </Button>
                        )
                    }
                />

                <p className="bg-surface text-foreground px-3 py-2.5 text-[13px]">
                    {t('master_data.statuses.flag_meaning')}
                </p>

                <p className="text-foreground text-xs">
                    {t('master_data.statuses.footer')}
                </p>
            </div>

            {canManage && (
                <MasterEditDialog
                    key={current?.id ?? 'new'}
                    open={editing !== null}
                    onOpenChange={(open) => !open && setEditing(null)}
                    title={
                        current
                            ? locked
                                ? t('master_data.statuses.edit_system_title')
                                : t('master_data.statuses.edit_title')
                            : t('master_data.statuses.add_title')
                    }
                    form={
                        current
                            ? StatusController.update.form(current.id)
                            : StatusController.store.form()
                    }
                >
                    {({ errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="status-name">
                                    {t('master_data.statuses.name')}
                                </Label>
                                <Input
                                    id="status-name"
                                    name="name"
                                    defaultValue={current?.name ?? ''}
                                    required
                                    autoFocus
                                />
                                <InputError message={errors.name} />
                            </div>

                            <fieldset className="grid gap-2">
                                <legend className="mb-1 text-[13px] font-bold">
                                    {t('master_data.statuses.flags_label')}
                                </legend>
                                {FLAGS.map((flag) => (
                                    <div key={flag} className="grid gap-1">
                                        <BooleanField
                                            name={flag}
                                            label={t(
                                                `master_data.statuses.flags.${flag}`,
                                            )}
                                            defaultChecked={
                                                current ? current[flag] : false
                                            }
                                            disabled={locked}
                                        />
                                        <InputError message={errors[flag]} />
                                    </div>
                                ))}
                            </fieldset>

                            {locked && (
                                <p className="bg-surface text-foreground px-3 py-2.5 text-xs">
                                    {t('master_data.statuses.system_locked')}
                                </p>
                            )}

                            {current && !locked && (
                                <BooleanField
                                    name="is_active"
                                    label={t('master_data.form.active')}
                                    defaultChecked={current.is_active}
                                />
                            )}
                        </>
                    )}
                </MasterEditDialog>
            )}
        </>
    );
}

Statuses.layout = {
    breadcrumbs: [
        { title: 'Master Data', href: masterDataIndex() },
        { title: 'Status Aset', href: StatusController.index() },
    ],
};
