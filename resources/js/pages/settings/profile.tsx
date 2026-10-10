import { Form, Head, Link, usePage } from '@inertiajs/react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { clearAllMoveCarts } from '@/hooks/use-move-cart';
import { useTranslation } from '@/lib/translations';
import { TENANT_CODE_CLASS } from '@/lib/tenant-colors';
import { logout } from '@/routes';
import { edit } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import type { Auth, TenantOption } from '@/types';

type Props = {
    tenants: TenantOption[];
};

type PageProps = {
    auth: Auth;
};

function capitalize(value: string): string {
    return value.charAt(0).toUpperCase() + value.slice(1);
}

/**
 * SCR-A04 — Profil Pengguna. Nama/email dapat diubah sendiri tanpa
 * konfirmasi kata sandi (PRD-10 § Identitas Akun Sendiri). Daftar tenant di
 * bawah ini baca-saja; pindah tenant adalah SCR-A03 (checkpoint 2.7), bukan
 * layar ini.
 *
 * Markup mengikuti frame Figma SCR-A04 (file `imqvNls3MUlzaPLksTmrua`, node
 * `39:17`).
 */
export default function Profile({ tenants }: Props) {
    const { auth } = usePage<PageProps>().props;
    const t = useTranslation();

    return (
        <>
            <Head title={t('profile.title')} />

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title={t('profile.title')}
                    description={t('profile.description')}
                />

                <Form
                    {...ProfileController.update.form()}
                    options={{
                        preserveScroll: true,
                    }}
                    className="space-y-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <p className="text-h5 font-extrabold">
                                {t('profile.identity_heading')}
                            </p>

                            <div className="grid gap-2">
                                <Label htmlFor="name">
                                    {t('profile.name_label')}
                                </Label>

                                <Input
                                    id="name"
                                    className="mt-1 block w-full"
                                    defaultValue={auth.user.name}
                                    name="name"
                                    required
                                    autoComplete="name"
                                />

                                <InputError
                                    className="mt-2"
                                    message={errors.name}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="email">
                                    {t('profile.email_label')}
                                </Label>

                                <Input
                                    id="email"
                                    type="email"
                                    className="mt-1 block w-full"
                                    defaultValue={auth.user.email}
                                    name="email"
                                    required
                                    autoComplete="username"
                                />

                                <InputError
                                    className="mt-2"
                                    message={errors.email}
                                />
                            </div>

                            <div className="bg-surface flex gap-2 px-3 py-2.5 text-[13px]">
                                <p>{t('profile.identity_assurance')}</p>
                            </div>

                            <div className="flex items-center gap-4">
                                <Button
                                    disabled={processing}
                                    data-test="update-profile-button"
                                >
                                    {t('profile.save')}
                                </Button>
                            </div>
                        </>
                    )}
                </Form>

                <div className="bg-divider h-px w-full" />

                <div className="space-y-3">
                    <p className="text-h5 font-extrabold">
                        {t('profile.tenant_heading')}
                    </p>

                    {tenants.map((tenant) => (
                        <div
                            key={tenant.id}
                            className="bg-surface flex w-full items-center justify-between gap-3 px-3 py-2"
                        >
                            <div className="flex items-center gap-3">
                                <div
                                    className={`text-background flex shrink-0 items-center justify-center px-2.5 py-1 font-mono text-[13px] font-bold ${TENANT_CODE_CLASS[tenant.code] ?? 'bg-tenant-sy'}`}
                                >
                                    {tenant.code}
                                </div>
                                <p className="text-sm">{tenant.name}</p>
                            </div>
                            <p className="text-label text-foreground/65">
                                {tenant.role_name ?? capitalize(tenant.type)}
                            </p>
                        </div>
                    ))}
                </div>

                <div className="bg-divider h-px w-full" />

                <div className="flex items-center justify-between">
                    <Button
                        variant="outline"
                        asChild
                        data-test="change-password-button"
                    >
                        <Link href={editSecurity()}>
                            {t('profile.change_password')}
                        </Link>
                    </Button>

                    <Link
                        href={logout()}
                        as="button"
                        onClick={clearAllMoveCarts}
                        className="text-accent-700 text-h4 font-semibold hover:underline"
                        data-test="profile-logout-button"
                    >
                        {t('profile.logout')}
                    </Link>
                </div>
            </div>
        </>
    );
}

Profile.layout = {
    breadcrumbs: [
        {
            title: 'Profil Pengguna',
            href: edit(),
        },
    ],
};
