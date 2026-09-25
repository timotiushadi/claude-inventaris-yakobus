import { Form, Head, Link } from '@inertiajs/react';
import UserController from '@/actions/App/Http/Controllers/UserController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/lib/translations';

type Props = {
    targetUser: { id: string; name: string; email: string };
};

/**
 * SCR-M02 Form Pengguna -- ubah (checkpoint 3.8). Sengaja hanya nama/email;
 * status aktif diubah lewat Nonaktifkan/Aktifkan Kembali di Detail Pengguna
 * (SCR-M04) supaya pemeriksaan jangkauan penuh AdminReach tidak terlewat
 * lewat form biasa ini (lihat catatan UpdateUserRequest).
 */
export default function UsersEdit({ targetUser }: Props) {
    const t = useTranslation();

    return (
        <>
            <Head title={t('users.form.edit_title')} />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <h1 className="text-h5 text-foreground font-extrabold">
                    {t('users.form.edit_title')}
                </h1>

                <Form
                    {...UserController.update.form(targetUser.id)}
                    className="flex max-w-md flex-col gap-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="user-edit-name">
                                    {t('users.form.name')}
                                </Label>
                                <Input
                                    id="user-edit-name"
                                    name="name"
                                    defaultValue={targetUser.name}
                                    maxLength={150}
                                    required
                                    autoFocus
                                />
                                <InputError message={errors.name} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="user-edit-email">
                                    {t('users.form.email')}
                                </Label>
                                <Input
                                    id="user-edit-email"
                                    name="email"
                                    type="email"
                                    defaultValue={targetUser.email}
                                    maxLength={191}
                                    required
                                />
                                <InputError message={errors.email} />
                            </div>

                            <p className="bg-surface text-foreground px-3 py-2.5 text-[13px]">
                                {t('users.form.identity_history_notice')}
                            </p>

                            <div className="flex items-center gap-2">
                                <Button disabled={processing}>
                                    {t('users.form.save')}
                                </Button>
                                <Button type="button" variant="outline" asChild>
                                    <Link
                                        href={UserController.show(
                                            targetUser.id,
                                        )}
                                    >
                                        {t('users.form.cancel')}
                                    </Link>
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

UsersEdit.layout = {
    breadcrumbs: [{ title: 'Pengguna & Akses', href: UserController.index() }],
};
