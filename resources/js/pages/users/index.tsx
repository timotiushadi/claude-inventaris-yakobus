import { Head, Link, router } from '@inertiajs/react';
import UserController from '@/actions/App/Http/Controllers/UserController';
import type { MasterTableColumn } from '@/components/master-data/master-table';
import { MasterTable } from '@/components/master-data/master-table';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/lib/translations';

type UserRow = {
    id: string;
    name: string;
    email: string;
    is_active: boolean;
    role_summary: string;
};

type Props = {
    users: UserRow[];
};

/**
 * SCR-M01 Daftar Pengguna, checkpoint 3.8 (FR-21). Seluruh akun sistem
 * terlihat (akun tidak bertenant); kolom "Akses" hanya menampilkan tenant
 * dalam jangkauan Admin yang masuk (PRD-10 § Jangkauan Admin). Tanpa tombol
 * Hapus -- akun tidak pernah dihapus, hanya dinonaktifkan (SCR-M04, di layar
 * Detail Pengguna).
 */
export default function UsersIndex({ users }: Props) {
    const t = useTranslation();

    const columns: MasterTableColumn<UserRow>[] = [
        {
            key: 'name',
            header: t('users.index.column_name'),
            sortValue: (user) => user.name,
            cell: (user) => user.name,
        },
        {
            key: 'email',
            header: t('users.index.column_email'),
            sortValue: (user) => user.email,
            cell: (user) => user.email,
        },
        {
            key: 'status',
            header: t('users.index.column_status'),
            sortValue: (user) => (user.is_active ? 0 : 1),
            cell: (user) =>
                user.is_active
                    ? t('users.index.status_active')
                    : t('users.index.status_inactive'),
        },
        {
            key: 'roles',
            header: t('users.index.column_roles'),
            cell: (user) => user.role_summary || '—',
        },
    ];

    return (
        <>
            <Head title={t('users.index.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div className="flex flex-col gap-1">
                    <h1 className="text-h5 text-foreground font-extrabold">
                        {t('users.index.title')}
                    </h1>
                    <p className="text-foreground text-[13px]">
                        {t('users.index.subtitle')}
                    </p>
                </div>

                <MasterTable
                    rows={users}
                    columns={columns}
                    searchText={(user) => `${user.name} ${user.email}`}
                    searchPlaceholder={t('users.index.search')}
                    rowLabel={(user) => user.name}
                    onEdit={(user) =>
                        router.visit(UserController.show(user.id).url)
                    }
                    action={
                        <Button type="button" asChild>
                            <Link href={UserController.create()}>
                                {t('users.index.add')}
                            </Link>
                        </Button>
                    }
                />
            </div>
        </>
    );
}

UsersIndex.layout = {
    breadcrumbs: [{ title: 'Pengguna & Akses', href: UserController.index() }],
};
