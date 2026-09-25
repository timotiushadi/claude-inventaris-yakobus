import { Form, Head, Link } from '@inertiajs/react';
import UserController from '@/actions/App/Http/Controllers/UserController';
import { BooleanField } from '@/components/master-data/boolean-field';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/lib/translations';

/**
 * SCR-M02 Form Pengguna -- tambah (checkpoint 3.8, FR-21). Admin mengisi
 * kata sandi sementara sendiri (K-4); akun baru selalu wajib ganti kata
 * sandi saat masuk pertama dan belum punya akses tenant mana pun sampai
 * diberi role lewat SCR-M03 (dibuka otomatis sesudah simpan).
 */
export default function UsersCreate() {
    const t = useTranslation();

    return (
        <>
            <Head title={t('users.form.create_title')} />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <h1 className="text-h5 text-foreground font-extrabold">
                    {t('users.form.create_title')}
                </h1>

                <Form
                    {...UserController.store.form()}
                    className="flex max-w-md flex-col gap-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="user-name">
                                    {t('users.form.name')}
                                </Label>
                                <Input
                                    id="user-name"
                                    name="name"
                                    maxLength={150}
                                    required
                                    autoFocus
                                />
                                <InputError message={errors.name} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="user-email">
                                    {t('users.form.email')}
                                </Label>
                                <Input
                                    id="user-email"
                                    name="email"
                                    type="email"
                                    maxLength={191}
                                    required
                                />
                                <InputError message={errors.email} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="user-temporary-password">
                                    {t('users.form.temporary_password')}
                                </Label>
                                <PasswordInput
                                    id="user-temporary-password"
                                    name="temporary_password"
                                    autoComplete="new-password"
                                    required
                                />
                                <InputError
                                    message={errors.temporary_password}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="user-temporary-password-confirmation">
                                    {t(
                                        'users.form.temporary_password_confirmation',
                                    )}
                                </Label>
                                <PasswordInput
                                    id="user-temporary-password-confirmation"
                                    name="temporary_password_confirmation"
                                    autoComplete="new-password"
                                    required
                                />
                            </div>

                            <div className="grid gap-1">
                                <BooleanField
                                    name="is_active"
                                    label={t('users.form.is_active')}
                                    defaultChecked
                                />
                            </div>

                            <div className="flex flex-col gap-2">
                                <p className="bg-surface text-foreground px-3 py-2.5 text-[13px]">
                                    {t('users.form.no_access_notice')}
                                </p>
                                <p className="bg-surface text-foreground px-3 py-2.5 text-[13px]">
                                    {t(
                                        'users.form.must_change_password_notice',
                                    )}
                                </p>
                                <p className="bg-surface text-foreground px-3 py-2.5 text-[13px]">
                                    {t('users.form.identity_history_notice')}
                                </p>
                            </div>

                            <div className="flex items-center gap-2">
                                <Button disabled={processing}>
                                    {t('users.form.save')}
                                </Button>
                                <Button type="button" variant="outline" asChild>
                                    <Link href={UserController.index()}>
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

UsersCreate.layout = {
    breadcrumbs: [
        { title: 'Pengguna & Akses', href: UserController.index() },
        { title: 'Tambah Pengguna', href: UserController.create() },
    ],
};
