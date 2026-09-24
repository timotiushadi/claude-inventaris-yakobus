import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import TransferReasonController from '@/actions/App/Http/Controllers/MasterData/TransferReasonController';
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

type Reason = {
    id: string;
    name: string;
    is_active: boolean;
    usage: number;
};

type Props = {
    reasons: Reason[];
    usingFixtureData: boolean;
};

/**
 * SCR-L08 Master Alasan Pemindahan (BR-141, DD-31), checkpoint 3.4 -- Figma
 * halaman 3 "SCR-L08" + dialog tambah/ubah. Layar Admin saja; rutenya sendiri
 * digerbangi `can:master.other.manage`. Daftar milik tenant aktif.
 */
export default function TransferReasons({ reasons, usingFixtureData }: Props) {
    const t = useTranslation();
    const [editing, setEditing] = useState<Reason | 'new' | null>(null);

    const columns: MasterTableColumn<Reason>[] = [
        {
            key: 'name',
            header: t('master_data.transfer_reasons.name'),
            sortValue: (reason) => reason.name,
            cell: (reason) => reason.name,
        },
        {
            key: 'status',
            header: t('master_data.transfer_reasons.status'),
            sortValue: (reason) => (reason.is_active ? 0 : 1),
            cell: (reason) =>
                reason.is_active
                    ? t('master_data.common.active')
                    : t('master_data.common.inactive'),
        },
        {
            key: 'usage',
            header: t('master_data.transfer_reasons.usage'),
            sortValue: (reason) => reason.usage,
            cell: (reason) => reason.usage,
        },
    ];

    const discard = (ids: string[]) =>
        router.delete(TransferReasonController.destroy().url, {
            data: { ids },
            preserveScroll: true,
        });

    const current = editing === 'new' ? null : editing;

    return (
        <>
            <Head title={t('master_data.transfer_reasons.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                {usingFixtureData && (
                    <WarningBanner>
                        {t('master_data.fixture_notice')}
                    </WarningBanner>
                )}

                <div className="flex flex-col gap-1">
                    <h1 className="text-h5 text-foreground font-extrabold">
                        {t('master_data.transfer_reasons.title')}
                    </h1>
                    <p className="text-foreground text-[13px]">
                        {t('master_data.transfer_reasons.subtitle')}
                    </p>
                </div>

                <ScopeNotice scope="tenant" />

                <MasterTable
                    rows={reasons}
                    columns={columns}
                    searchText={(reason) => reason.name}
                    searchPlaceholder={t('master_data.transfer_reasons.search')}
                    rowLabel={(reason) => reason.name}
                    onDiscard={discard}
                    onEdit={setEditing}
                    action={
                        <Button type="button" onClick={() => setEditing('new')}>
                            {t('master_data.transfer_reasons.add')}
                        </Button>
                    }
                />

                <p className="text-foreground text-xs">
                    {t('master_data.transfer_reasons.closed_list')}
                </p>
            </div>

            <MasterEditDialog
                key={current?.id ?? 'new'}
                open={editing !== null}
                onOpenChange={(open) => !open && setEditing(null)}
                title={
                    current
                        ? t('master_data.transfer_reasons.edit_title')
                        : t('master_data.transfer_reasons.add_title')
                }
                form={
                    current
                        ? TransferReasonController.update.form(current.id)
                        : TransferReasonController.store.form()
                }
            >
                {({ errors }) => (
                    <>
                        <div className="grid gap-2">
                            <Label htmlFor="reason-name">
                                {t('master_data.transfer_reasons.name')}
                            </Label>
                            <Input
                                id="reason-name"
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

TransferReasons.layout = {
    breadcrumbs: [
        { title: 'Master Data', href: masterDataIndex() },
        { title: 'Alasan Pemindahan', href: TransferReasonController.index() },
    ],
};
