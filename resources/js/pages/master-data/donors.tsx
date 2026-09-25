import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import DonorController from '@/actions/App/Http/Controllers/MasterData/DonorController';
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

type Donor = {
    id: string;
    name: string;
    phone: string | null;
    address: string | null;
    is_active: boolean;
};

type Props = {
    donors: Donor[];
    canManage: boolean;
};

/**
 * SCR-L10 Master Donatur (BR-151, FR-11), checkpoint 3.5 -- Figma halaman 3
 * "SCR-L10" + dialog tambah/ubah. Baris yang tampil sudah disaring server
 * per tenant (BR-151): SY melihat semua, Stasi/Kapel hanya donatur yang
 * pernah menyumbang ke tenant itu -- lihat {@see \App\Http\Controllers\MasterData\DonorController}.
 */
export default function Donors({ donors, canManage }: Props) {
    const t = useTranslation();
    const [editing, setEditing] = useState<Donor | 'new' | null>(null);

    const columns: MasterTableColumn<Donor>[] = [
        {
            key: 'name',
            header: t('master_data.donors.name'),
            sortValue: (donor) => donor.name,
            cell: (donor) => donor.name,
        },
        {
            key: 'phone',
            header: t('master_data.donors.phone'),
            cell: (donor) => donor.phone ?? '—',
        },
        {
            key: 'address',
            header: t('master_data.donors.address'),
            cell: (donor) => donor.address ?? '—',
        },
        {
            key: 'status',
            header: t('master_data.donors.status'),
            sortValue: (donor) => (donor.is_active ? 0 : 1),
            cell: (donor) =>
                donor.is_active
                    ? t('master_data.common.active')
                    : t('master_data.common.inactive'),
        },
    ];

    const discard = (ids: string[]) =>
        router.delete(DonorController.destroy().url, {
            data: { ids },
            preserveScroll: true,
        });

    const current = editing === 'new' ? null : editing;

    return (
        <>
            <Head title={t('master_data.donors.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div className="flex flex-col gap-1">
                    <h1 className="text-h5 text-foreground font-extrabold">
                        {t('master_data.donors.title')}
                    </h1>
                    <p className="text-foreground text-[13px]">
                        {t('master_data.donors.subtitle')}
                    </p>
                </div>

                <ScopeNotice scope="shared" />

                <MasterTable
                    rows={donors}
                    columns={columns}
                    searchText={(donor) => donor.name}
                    searchPlaceholder={t('master_data.donors.search')}
                    rowLabel={(donor) => donor.name}
                    onDiscard={canManage ? discard : undefined}
                    onEdit={canManage ? setEditing : undefined}
                    action={
                        canManage && (
                            <Button
                                type="button"
                                onClick={() => setEditing('new')}
                            >
                                {t('master_data.donors.add')}
                            </Button>
                        )
                    }
                />

                <p className="text-foreground text-xs">
                    {t('master_data.donors.anonymous_note')}
                </p>
                {!canManage && (
                    <p className="text-foreground text-xs">
                        {t('master_data.donors.view_only_note')}
                    </p>
                )}
            </div>

            {canManage && (
                <MasterEditDialog
                    key={current?.id ?? 'new'}
                    open={editing !== null}
                    onOpenChange={(open) => !open && setEditing(null)}
                    title={
                        current
                            ? t('master_data.donors.edit_title')
                            : t('master_data.donors.add_title')
                    }
                    form={
                        current
                            ? DonorController.update.form(current.id)
                            : DonorController.store.form()
                    }
                >
                    {({ errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="donor-name">
                                    {t('master_data.donors.name')}
                                </Label>
                                <Input
                                    id="donor-name"
                                    name="name"
                                    defaultValue={current?.name ?? ''}
                                    maxLength={150}
                                    required
                                    autoFocus
                                />
                                <InputError message={errors.name} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="donor-phone">
                                    {t('master_data.donors.phone')}
                                </Label>
                                <Input
                                    id="donor-phone"
                                    name="phone"
                                    defaultValue={current?.phone ?? ''}
                                    maxLength={30}
                                    placeholder="0812xxxxxxx"
                                />
                                <InputError message={errors.phone} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="donor-address">
                                    {t('master_data.donors.address')}
                                </Label>
                                <Input
                                    id="donor-address"
                                    name="address"
                                    defaultValue={current?.address ?? ''}
                                    maxLength={500}
                                />
                                <InputError message={errors.address} />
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
            )}
        </>
    );
}

Donors.layout = {
    breadcrumbs: [
        { title: 'Master Data', href: masterDataIndex() },
        { title: 'Donatur', href: DonorController.index() },
    ],
};
