import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import UserController from '@/actions/App/Http/Controllers/UserController';
import UserRoleController from '@/actions/App/Http/Controllers/UserRoleController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useTranslation } from '@/lib/translations';

type TenantOption = { id: string; code: string; name: string };
type RoleOption = { id: string; name: string };

type Props = {
    targetUser: { id: string; name: string };
    hasReach: boolean;
    addableTenants: TenantOption[];
    assignableRoles: RoleOption[];
};

/**
 * SCR-M03 Beri Akses per Gereja (checkpoint 3.8, FR-21). Dibuka otomatis
 * sesudah bikin akun baru, atau lewat tombol "Tambah Akses" di Detail
 * Pengguna -- keputusan sesi ini: layar ini boleh dibuka ulang, bukan cuma
 * sekali di alur bikin akun.
 */
export default function UsersRolesCreate({
    targetUser,
    hasReach,
    addableTenants,
    assignableRoles,
}: Props) {
    const t = useTranslation();
    const noAddableTenants = addableTenants.length === 0;
    const [tenantId, setTenantId] = useState('');
    const [roleId, setRoleId] = useState('');

    return (
        <>
            <Head title={t('users.role_grant.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div className="flex flex-col gap-1">
                    <h1 className="text-h5 text-foreground font-extrabold">
                        {t('users.role_grant.title')}
                    </h1>
                    <p className="text-foreground text-[13px]">
                        {t('users.role_grant.subtitle', {
                            name: targetUser.name,
                        })}
                    </p>
                </div>

                {noAddableTenants ? (
                    <p className="bg-surface text-foreground px-3 py-2.5 text-[13px]">
                        {hasReach
                            ? t('users.role_grant.no_addable_tenants')
                            : t('users.role_grant.no_reachable_tenants')}
                    </p>
                ) : (
                    <Form
                        {...UserRoleController.store.form(targetUser.id)}
                        className="flex max-w-md flex-col gap-4"
                    >
                        {({ errors, processing }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="role-grant-tenant">
                                        {t('users.role_grant.tenant')}
                                    </Label>
                                    <input
                                        type="hidden"
                                        name="tenant_id"
                                        value={tenantId}
                                    />
                                    <Select
                                        value={tenantId || undefined}
                                        onValueChange={setTenantId}
                                    >
                                        <SelectTrigger
                                            id="role-grant-tenant"
                                            className="w-full"
                                        >
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {addableTenants.map((tenant) => (
                                                <SelectItem
                                                    key={tenant.id}
                                                    value={tenant.id}
                                                >
                                                    {tenant.code} —{' '}
                                                    {tenant.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.tenant_id} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="role-grant-role">
                                        {t('users.role_grant.role')}
                                    </Label>
                                    <input
                                        type="hidden"
                                        name="role_id"
                                        value={roleId}
                                    />
                                    <Select
                                        value={roleId || undefined}
                                        onValueChange={setRoleId}
                                    >
                                        <SelectTrigger
                                            id="role-grant-role"
                                            className="w-full"
                                        >
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {assignableRoles.map((role) => (
                                                <SelectItem
                                                    key={role.id}
                                                    value={role.id}
                                                >
                                                    {role.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.role_id} />
                                </div>

                                <div className="flex items-center gap-2">
                                    <Button disabled={processing}>
                                        {t('users.role_grant.save')}
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        asChild
                                    >
                                        <Link
                                            href={UserController.show(
                                                targetUser.id,
                                            )}
                                        >
                                            {t('users.role_grant.skip_for_now')}
                                        </Link>
                                    </Button>
                                </div>
                            </>
                        )}
                    </Form>
                )}

                {noAddableTenants && (
                    <div>
                        <Button type="button" variant="outline" asChild>
                            <Link href={UserController.show(targetUser.id)}>
                                {t('users.role_grant.cancel')}
                            </Link>
                        </Button>
                    </div>
                )}
            </div>
        </>
    );
}

UsersRolesCreate.layout = {
    breadcrumbs: [{ title: 'Pengguna & Akses', href: UserController.index() }],
};
