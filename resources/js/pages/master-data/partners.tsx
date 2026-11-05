import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import PartnerController from '@/actions/App/Http/Controllers/MasterData/PartnerController';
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
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useTranslation } from '@/lib/translations';
import { index as masterDataIndex } from '@/routes/master-data';

type Partner = {
    id: string;
    name: string;
    role: 'supplier' | 'vendor' | 'both';
    work_category: string | null;
    bank_account: string;
    contact_pic: string;
    phone: string | null;
    address: string;
    is_active: boolean;
};

type Props = {
    partners: Partner[];
    canManage: boolean;
};

/**
 * SCR-L09 Master Mitra (BR-152, FR-11), checkpoint 3.5 -- Figma halaman 3
 * "SCR-L09" + dialog tambah/ubah. Hanya Admin tenant SY mengelola
 * (`canManage` dari server, {@see \App\Policies\PartnerPolicy}); tenant lain
 * hanya melihat, walau memegang kapabilitas `master.partner.manage`.
 */
export default function Partners({ partners, canManage }: Props) {
    const t = useTranslation();
    const [editing, setEditing] = useState<Partner | 'new' | null>(null);
    const [role, setRole] = useState<'supplier' | 'vendor' | 'both'>(
        'supplier',
    );

    const roleLabel = (value: Partner['role']) =>
        value === 'vendor'
            ? t('master_data.partners.role_vendor')
            : value === 'both'
              ? t('master_data.partners.role_both')
              : t('master_data.partners.role_supplier');

    const columns: MasterTableColumn<Partner>[] = [
        {
            key: 'name',
            header: t('master_data.partners.name'),
            sortValue: (partner) => partner.name,
            cell: (partner) => partner.name,
        },
        {
            key: 'role',
            header: t('master_data.partners.role'),
            sortValue: (partner) => partner.role,
            cell: (partner) => roleLabel(partner.role),
        },
        {
            key: 'work_category',
            header: t('master_data.partners.work_category'),
            cell: (partner) => partner.work_category ?? '—',
        },
        {
            key: 'bank_account',
            header: t('master_data.partners.bank_account'),
            cell: (partner) => partner.bank_account,
        },
        {
            key: 'contact_pic',
            header: t('master_data.partners.contact_pic'),
            cell: (partner) => partner.contact_pic,
        },
        {
            key: 'phone',
            header: t('master_data.partners.phone_column'),
            cell: (partner) => partner.phone ?? '—',
        },
        {
            key: 'address',
            header: t('master_data.partners.address'),
            cell: (partner) => partner.address,
        },
        {
            key: 'status',
            header: t('master_data.partners.status'),
            sortValue: (partner) => (partner.is_active ? 0 : 1),
            cell: (partner) =>
                partner.is_active
                    ? t('master_data.common.active')
                    : t('master_data.common.inactive'),
        },
    ];

    const discard = (ids: string[]) =>
        router.delete(PartnerController.destroy().url, {
            data: { ids },
            preserveScroll: true,
        });

    const current = editing === 'new' ? null : editing;

    return (
        <>
            <Head title={t('master_data.partners.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div className="flex flex-col gap-1">
                    <h1 className="text-h5 text-foreground font-extrabold">
                        {t('master_data.partners.title')}
                    </h1>
                    <p className="text-foreground text-[13px]">
                        {t('master_data.partners.subtitle')}
                    </p>
                </div>

                <ScopeNotice scope="shared" />

                {!canManage && (
                    <WarningBanner>
                        {t('master_data.partners.view_only_note')}
                    </WarningBanner>
                )}

                <MasterTable
                    rows={partners}
                    columns={columns}
                    searchText={(partner) =>
                        `${partner.name} ${partner.contact_pic} ${partner.phone ?? ''}`
                    }
                    searchPlaceholder={t('master_data.partners.search')}
                    rowLabel={(partner) => partner.name}
                    onDiscard={canManage ? discard : undefined}
                    onEdit={
                        canManage
                            ? (partner) => {
                                  setRole(partner.role);
                                  setEditing(partner);
                              }
                            : undefined
                    }
                    action={
                        canManage && (
                            <Button
                                type="button"
                                onClick={() => {
                                    setRole('supplier');
                                    setEditing('new');
                                }}
                            >
                                {t('master_data.partners.add')}
                            </Button>
                        )
                    }
                />

                <p className="text-foreground text-xs">
                    {t('master_data.partners.sy_only_note')}
                </p>
            </div>

            {canManage && (
                <MasterEditDialog
                    key={current?.id ?? 'new'}
                    open={editing !== null}
                    onOpenChange={(open) => !open && setEditing(null)}
                    wide
                    title={
                        current
                            ? t('master_data.partners.edit_title')
                            : t('master_data.partners.add_title')
                    }
                    form={
                        current
                            ? PartnerController.update.form(current.id)
                            : PartnerController.store.form()
                    }
                >
                    {({ errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="partner-name">
                                    {t('master_data.partners.name')}
                                </Label>
                                <Input
                                    id="partner-name"
                                    name="name"
                                    defaultValue={current?.name ?? ''}
                                    maxLength={150}
                                    required
                                    autoFocus
                                />
                                <InputError message={errors.name} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="partner-role">
                                    {t('master_data.partners.role')}
                                </Label>
                                <Select
                                    value={role}
                                    onValueChange={(value) =>
                                        setRole(value as Partner['role'])
                                    }
                                >
                                    <SelectTrigger
                                        id="partner-role"
                                        className="w-full"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="supplier">
                                            {t(
                                                'master_data.partners.role_supplier',
                                            )}
                                        </SelectItem>
                                        <SelectItem value="vendor">
                                            {t(
                                                'master_data.partners.role_vendor',
                                            )}
                                        </SelectItem>
                                        <SelectItem value="both">
                                            {t(
                                                'master_data.partners.role_both',
                                            )}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <input type="hidden" name="role" value={role} />
                                <InputError message={errors.role} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="partner-work-category">
                                    {t('master_data.partners.work_category')}
                                </Label>
                                <Input
                                    id="partner-work-category"
                                    name="work_category"
                                    defaultValue={current?.work_category ?? ''}
                                    maxLength={150}
                                    required={role !== 'supplier'}
                                />
                                <p className="text-foreground text-xs">
                                    {t(
                                        'master_data.partners.work_category_hint',
                                    )}
                                </p>
                                <InputError message={errors.work_category} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="partner-bank-account">
                                    {t('master_data.partners.bank_account')}
                                </Label>
                                <Input
                                    id="partner-bank-account"
                                    name="bank_account"
                                    defaultValue={current?.bank_account ?? ''}
                                    maxLength={100}
                                    required
                                />
                                <InputError message={errors.bank_account} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="partner-contact-pic">
                                    {t('master_data.partners.contact_pic')}
                                </Label>
                                <Input
                                    id="partner-contact-pic"
                                    name="contact_pic"
                                    defaultValue={current?.contact_pic ?? ''}
                                    maxLength={150}
                                    required
                                />
                                <InputError message={errors.contact_pic} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="partner-phone">
                                    {t('master_data.partners.phone')}
                                </Label>
                                <Input
                                    id="partner-phone"
                                    name="phone"
                                    type="tel"
                                    defaultValue={current?.phone ?? ''}
                                    maxLength={30}
                                />
                                <InputError message={errors.phone} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="partner-address">
                                    {t('master_data.partners.address')}
                                </Label>
                                <Input
                                    id="partner-address"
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

Partners.layout = {
    breadcrumbs: [
        { title: 'Master Data', href: masterDataIndex() },
        { title: 'Mitra', href: PartnerController.index() },
    ],
};
