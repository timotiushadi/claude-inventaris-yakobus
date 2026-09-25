import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import BorrowerController from '@/actions/App/Http/Controllers/MasterData/BorrowerController';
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

type Borrower = {
    id: string;
    name: string;
    institution: string;
    phone: string;
    address: string;
    is_active: boolean;
    usage: number;
};

type Props = {
    borrowers: Borrower[];
    canManage: boolean;
    usingFixtureData: boolean;
};

/**
 * SCR-L11 Master Peminjam (BR-148, BR-155, DD-30, DD-40), checkpoint 3.4 --
 * Figma halaman 3 "SCR-L11" + dialog tambah/ubah. Admin mengelola; Inventaris
 * dan Sarpras hanya melihat (`canManage` dari server), jadi tombol tambah,
 * ubah, dan hapus tidak dirender bagi mereka.
 */
export default function Borrowers({
    borrowers,
    canManage,
    usingFixtureData,
}: Props) {
    const t = useTranslation();
    const [editing, setEditing] = useState<Borrower | 'new' | null>(null);

    const columns: MasterTableColumn<Borrower>[] = [
        {
            key: 'name',
            header: t('master_data.borrowers.name'),
            sortValue: (borrower) => borrower.name,
            cell: (borrower) => borrower.name,
        },
        {
            key: 'institution',
            header: t('master_data.borrowers.institution'),
            sortValue: (borrower) => borrower.institution,
            cell: (borrower) => borrower.institution,
        },
        {
            key: 'phone',
            header: t('master_data.borrowers.phone'),
            cell: (borrower) => borrower.phone,
        },
        {
            key: 'address',
            header: t('master_data.borrowers.address'),
            cell: (borrower) => borrower.address,
        },
        {
            key: 'status',
            header: t('master_data.borrowers.status'),
            sortValue: (borrower) => (borrower.is_active ? 0 : 1),
            cell: (borrower) =>
                borrower.is_active
                    ? t('master_data.common.active')
                    : t('master_data.common.inactive'),
        },
        {
            key: 'usage',
            header: t('master_data.borrowers.usage'),
            sortValue: (borrower) => borrower.usage,
            cell: (borrower) => borrower.usage,
        },
    ];

    const discard = (ids: string[]) =>
        router.delete(BorrowerController.destroy().url, {
            data: { ids },
            preserveScroll: true,
        });

    const current = editing === 'new' ? null : editing;

    return (
        <>
            <Head title={t('master_data.borrowers.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                {usingFixtureData && (
                    <WarningBanner>
                        {t('master_data.fixture_notice')}
                    </WarningBanner>
                )}

                <div className="flex flex-col gap-1">
                    <h1 className="text-h5 text-foreground font-extrabold">
                        {t('master_data.borrowers.title')}
                    </h1>
                    <p className="text-foreground text-[13px]">
                        {t('master_data.borrowers.subtitle')}
                    </p>
                </div>

                <ScopeNotice scope="tenant" />

                <MasterTable
                    rows={borrowers}
                    columns={columns}
                    searchText={(borrower) =>
                        `${borrower.name} ${borrower.institution}`
                    }
                    searchPlaceholder={t('master_data.borrowers.search')}
                    rowLabel={(borrower) => borrower.name}
                    onDiscard={canManage ? discard : undefined}
                    onEdit={canManage ? setEditing : undefined}
                    action={
                        canManage && (
                            <Button
                                type="button"
                                onClick={() => setEditing('new')}
                            >
                                {t('master_data.borrowers.add')}
                            </Button>
                        )
                    }
                />

                <p className="text-foreground text-xs">
                    {t('master_data.borrowers.internal_note')}
                </p>
                {!canManage && (
                    <p className="text-foreground text-xs">
                        {t('master_data.borrowers.view_only_note')}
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
                            ? t('master_data.borrowers.edit_title')
                            : t('master_data.borrowers.add_title')
                    }
                    form={
                        current
                            ? BorrowerController.update.form(current.id)
                            : BorrowerController.store.form()
                    }
                >
                    {({ errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="borrower-name">
                                    {t('master_data.borrowers.name')}
                                </Label>
                                <Input
                                    id="borrower-name"
                                    name="name"
                                    defaultValue={current?.name ?? ''}
                                    maxLength={100}
                                    required
                                    autoFocus
                                />
                                <InputError message={errors.name} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="borrower-institution">
                                    {t('master_data.borrowers.institution')}
                                </Label>
                                <Input
                                    id="borrower-institution"
                                    name="institution"
                                    defaultValue={current?.institution ?? ''}
                                    maxLength={150}
                                    required
                                />
                                <InputError message={errors.institution} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="borrower-phone">
                                    {t('master_data.borrowers.phone')}
                                </Label>
                                <Input
                                    id="borrower-phone"
                                    name="phone"
                                    defaultValue={current?.phone ?? ''}
                                    maxLength={30}
                                    required
                                />
                                <InputError message={errors.phone} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="borrower-address">
                                    {t('master_data.borrowers.address')}
                                </Label>
                                <Input
                                    id="borrower-address"
                                    name="address"
                                    defaultValue={current?.address ?? ''}
                                    maxLength={500}
                                    required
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

Borrowers.layout = {
    breadcrumbs: [
        { title: 'Master Data', href: masterDataIndex() },
        { title: 'Peminjam', href: BorrowerController.index() },
    ],
};
