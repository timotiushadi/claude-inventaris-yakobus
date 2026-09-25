import { Form, Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import UserController from '@/actions/App/Http/Controllers/UserController';
import UserRoleController from '@/actions/App/Http/Controllers/UserRoleController';
import InputError from '@/components/input-error';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useTranslation } from '@/lib/translations';

type RoleRow = {
    tenant_id: string;
    tenant_code: string;
    tenant_name: string;
    role_id: string;
    role_name: string;
    granted_at: string;
};

type RoleOption = { id: string; name: string };

type RoleEvent = {
    id: string;
    event: 'granted' | 'revoked' | 'reactivated' | 'role_changed';
    tenant_code: string;
    role_name: string;
    actor_name: string;
    created_at: string;
};

type IdentityEvent = {
    id: string;
    field: 'name' | 'email';
    old_value: string;
    new_value: string;
    actor_name: string;
    created_at: string;
};

type Props = {
    targetUser: { id: string; name: string; email: string; is_active: boolean };
    roles: RoleRow[];
    assignableRoles: RoleOption[];
    addableTenants: { id: string; code: string; name: string }[];
    canChangeStatus: boolean;
    roleEvents: RoleEvent[];
    identityEvents: IdentityEvent[];
};

/**
 * SCR-M05 Detail Pengguna, termasuk bagian SCR-M04 Cabut Role / Nonaktifkan /
 * Aktifkan Kembali (keputusan sesi ini: satu layar, bukan layar tersendiri).
 * Checkpoint 3.8, FR-21, PRD-10 § Jangkauan Admin.
 */
export default function UsersShow({
    targetUser,
    roles,
    assignableRoles,
    canChangeStatus,
    roleEvents,
    identityEvents,
}: Props) {
    const t = useTranslation();
    const [changingRoleFor, setChangingRoleFor] = useState<RoleRow | null>(
        null,
    );
    const [newRoleId, setNewRoleId] = useState('');
    const [revoking, setRevoking] = useState<RoleRow | null>(null);
    const [statusAction, setStatusAction] = useState<
        'deactivate' | 'reactivate' | null
    >(null);

    const eventLabel: Record<RoleEvent['event'], string> = {
        granted: t('users.detail.event_granted'),
        revoked: t('users.detail.event_revoked'),
        reactivated: t('users.detail.event_reactivated'),
        role_changed: t('users.detail.event_role_changed'),
    };

    const fieldLabel: Record<IdentityEvent['field'], string> = {
        name: t('users.detail.field_name'),
        email: t('users.detail.field_email'),
    };

    const otherAssignableRoles = changingRoleFor
        ? assignableRoles.filter((role) => role.id !== changingRoleFor.role_id)
        : [];

    return (
        <>
            <Head title={t('users.detail.title')} />

            <div className="flex h-full flex-1 flex-col gap-6 p-4">
                <div className="flex flex-col gap-2">
                    <p className="text-h5 text-foreground font-extrabold">
                        {t('users.detail.identity_heading')}
                    </p>
                    <p className="text-foreground text-sm font-semibold">
                        {targetUser.name}
                    </p>
                    <p className="text-foreground text-[13px]">
                        {targetUser.email}
                    </p>
                    <p className="text-foreground text-[13px]">
                        {targetUser.is_active
                            ? t('users.detail.status_active')
                            : t('users.detail.status_inactive')}
                    </p>
                    <div>
                        <Button type="button" variant="outline" asChild>
                            <Link href={UserController.edit(targetUser.id)}>
                                {t('users.detail.edit_identity')}
                            </Link>
                        </Button>
                    </div>
                </div>

                <div className="bg-divider h-px w-full" />

                <div className="flex flex-col gap-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <p className="text-h5 text-foreground font-extrabold">
                            {t('users.detail.access_heading')}
                        </p>
                        <Button type="button" asChild>
                            <Link
                                href={UserRoleController.create(targetUser.id)}
                            >
                                {t('users.detail.add_access')}
                            </Link>
                        </Button>
                    </div>

                    {roles.length === 0 ? (
                        <p className="text-foreground text-[13px]">
                            {t('users.detail.no_access')}
                        </p>
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>
                                        {t('users.detail.column_tenant')}
                                    </TableHead>
                                    <TableHead>
                                        {t('users.detail.column_role')}
                                    </TableHead>
                                    <TableHead>
                                        {t('users.detail.column_granted_at')}
                                    </TableHead>
                                    <TableHead />
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {roles.map((role) => (
                                    <TableRow key={role.tenant_id}>
                                        <TableCell>
                                            {role.tenant_code} —{' '}
                                            {role.tenant_name}
                                        </TableCell>
                                        <TableCell>{role.role_name}</TableCell>
                                        <TableCell>{role.granted_at}</TableCell>
                                        <TableCell>
                                            <div className="flex gap-2">
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={() => {
                                                        setNewRoleId('');
                                                        setChangingRoleFor(
                                                            role,
                                                        );
                                                    }}
                                                >
                                                    {t(
                                                        'users.detail.change_role',
                                                    )}
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={() =>
                                                        setRevoking(role)
                                                    }
                                                >
                                                    {t(
                                                        'users.detail.revoke_role',
                                                    )}
                                                </Button>
                                            </div>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}
                </div>

                <div className="bg-divider h-px w-full" />

                <div className="flex flex-col gap-2">
                    {canChangeStatus ? (
                        <div>
                            {targetUser.is_active ? (
                                <Button
                                    type="button"
                                    variant="destructive"
                                    onClick={() =>
                                        setStatusAction('deactivate')
                                    }
                                >
                                    {t('users.detail.deactivate')}
                                </Button>
                            ) : (
                                <Button
                                    type="button"
                                    onClick={() =>
                                        setStatusAction('reactivate')
                                    }
                                >
                                    {t('users.detail.reactivate')}
                                </Button>
                            )}
                        </div>
                    ) : (
                        <p className="text-foreground text-[13px]">
                            {t('users.detail.no_status_reach_notice')}
                        </p>
                    )}
                </div>

                <div className="bg-divider h-px w-full" />

                <div className="flex flex-col gap-3">
                    <p className="text-h5 text-foreground font-extrabold">
                        {t('users.detail.role_history_heading')}
                    </p>
                    {roleEvents.length === 0 ? (
                        <p className="text-foreground text-[13px]">
                            {t('users.detail.no_history')}
                        </p>
                    ) : (
                        <div className="flex flex-col gap-2">
                            {roleEvents.map((event) => (
                                <p
                                    key={event.id}
                                    className="border-divider border-b pb-2 text-[13px]"
                                >
                                    {event.created_at} — {event.tenant_code}:{' '}
                                    {eventLabel[event.event]} {event.role_name}{' '}
                                    ({event.actor_name})
                                </p>
                            ))}
                        </div>
                    )}
                </div>

                <div className="flex flex-col gap-3">
                    <p className="text-h5 text-foreground font-extrabold">
                        {t('users.detail.identity_history_heading')}
                    </p>
                    {identityEvents.length === 0 ? (
                        <p className="text-foreground text-[13px]">
                            {t('users.detail.no_history')}
                        </p>
                    ) : (
                        <div className="flex flex-col gap-2">
                            {identityEvents.map((event) => (
                                <p
                                    key={event.id}
                                    className="border-divider border-b pb-2 text-[13px]"
                                >
                                    {event.created_at} —{' '}
                                    {fieldLabel[event.field]}: {event.old_value}{' '}
                                    → {event.new_value} ({event.actor_name})
                                </p>
                            ))}
                        </div>
                    )}
                </div>
            </div>

            {/* Ganti Role */}
            <AlertDialog
                open={changingRoleFor !== null}
                onOpenChange={(open) => !open && setChangingRoleFor(null)}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            {changingRoleFor &&
                                t('users.detail.change_role_title', {
                                    tenant: `${changingRoleFor.tenant_code} — ${changingRoleFor.tenant_name}`,
                                })}
                        </AlertDialogTitle>
                    </AlertDialogHeader>

                    {changingRoleFor && (
                        <Form
                            {...UserRoleController.update.form({
                                user: targetUser.id,
                                tenant: changingRoleFor.tenant_id,
                            })}
                            onSuccess={() => setChangingRoleFor(null)}
                            className="flex flex-col gap-4"
                        >
                            {({ errors, processing }) => (
                                <>
                                    <div className="grid gap-1">
                                        <Label>
                                            {t(
                                                'users.detail.change_role_current',
                                            )}
                                        </Label>
                                        <p className="text-foreground text-sm">
                                            {changingRoleFor.role_name}
                                        </p>
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="change-role-new">
                                            {t('users.detail.change_role_new')}
                                        </Label>
                                        <input
                                            type="hidden"
                                            name="role_id"
                                            value={newRoleId}
                                        />
                                        <Select
                                            value={newRoleId || undefined}
                                            onValueChange={setNewRoleId}
                                        >
                                            <SelectTrigger
                                                id="change-role-new"
                                                className="w-full"
                                            >
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {otherAssignableRoles.map(
                                                    (role) => (
                                                        <SelectItem
                                                            key={role.id}
                                                            value={role.id}
                                                        >
                                                            {role.name}
                                                        </SelectItem>
                                                    ),
                                                )}
                                            </SelectContent>
                                        </Select>
                                        <InputError message={errors.role_id} />
                                    </div>
                                    <AlertDialogFooter>
                                        <AlertDialogCancel type="button">
                                            {t('users.detail.cancel')}
                                        </AlertDialogCancel>
                                        <Button
                                            type="submit"
                                            disabled={!newRoleId || processing}
                                        >
                                            {processing && <Spinner />}
                                            {t('users.detail.confirm')}
                                        </Button>
                                    </AlertDialogFooter>
                                </>
                            )}
                        </Form>
                    )}
                </AlertDialogContent>
            </AlertDialog>

            {/* Cabut Role */}
            <AlertDialog
                open={revoking !== null}
                onOpenChange={(open) => !open && setRevoking(null)}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            {revoking &&
                                t('users.detail.revoke_confirm_title', {
                                    name: targetUser.name,
                                    tenant: `${revoking.tenant_code} — ${revoking.tenant_name}`,
                                })}
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            {t('users.detail.revoke_confirm_body')}
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>
                            {t('users.detail.cancel')}
                        </AlertDialogCancel>
                        <AlertDialogAction
                            onClick={() => {
                                if (!revoking) {
                                    return;
                                }

                                router.delete(
                                    UserRoleController.destroy({
                                        user: targetUser.id,
                                        tenant: revoking.tenant_id,
                                    }).url,
                                    { preserveScroll: true },
                                );
                                setRevoking(null);
                            }}
                        >
                            {t('users.detail.revoke_role')}
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>

            {/* Nonaktifkan / Aktifkan Kembali */}
            <AlertDialog
                open={statusAction !== null}
                onOpenChange={(open) => !open && setStatusAction(null)}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            {statusAction === 'deactivate' &&
                                t('users.detail.deactivate_confirm_title', {
                                    name: targetUser.name,
                                })}
                            {statusAction === 'reactivate' &&
                                t('users.detail.reactivate_confirm_title', {
                                    name: targetUser.name,
                                })}
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            {statusAction === 'deactivate'
                                ? t('users.detail.deactivate_confirm_body')
                                : t('users.detail.reactivate_confirm_body')}
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>
                            {t('users.detail.cancel')}
                        </AlertDialogCancel>
                        <AlertDialogAction
                            onClick={() => {
                                const action = statusAction;
                                setStatusAction(null);

                                if (action === 'deactivate') {
                                    router.put(
                                        UserController.deactivate(targetUser.id)
                                            .url,
                                        {},
                                        { preserveScroll: true },
                                    );
                                } else if (action === 'reactivate') {
                                    router.put(
                                        UserController.reactivate(targetUser.id)
                                            .url,
                                        {},
                                        { preserveScroll: true },
                                    );
                                }
                            }}
                        >
                            {statusAction === 'deactivate'
                                ? t('users.detail.deactivate')
                                : t('users.detail.reactivate')}
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </>
    );
}

UsersShow.layout = {
    breadcrumbs: [{ title: 'Pengguna & Akses', href: UserController.index() }],
};
