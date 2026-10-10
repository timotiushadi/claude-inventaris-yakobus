import { Form, Head, Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { clearAllMoveCarts } from '@/hooks/use-move-cart';
import { TENANT_CODE_CLASS } from '@/lib/tenant-colors';
import { useTranslation } from '@/lib/translations';
import { logout } from '@/routes';
import { store } from '@/routes/tenant/selection';
import type { TenantOption, User } from '@/types';

type Props = {
    tenants: TenantOption[];
    auth: {
        user: User;
    };
};

function capitalize(value: string): string {
    return value.charAt(0).toUpperCase() + value.slice(1);
}

/**
 * SCR-A02 — selalu tampil setelah login, termasuk bagi pengguna dengan satu
 * tenant; tidak ada auto-select (UI Blueprint v2.0 G-1/U-04). Hanya tenant
 * dengan baris eksplisit `user_tenant_roles` yang tampil di sini (BR-167).
 *
 * Markup mengikuti frame Figma SCR-A02 (file `imqvNls3MUlzaPLksTmrua`, node
 * `36:17`) apa adanya — lihat `resources/js/layouts/tenant-select-layout.tsx`
 * untuk bingkai penuh-lebar tanpa logonya.
 */
export default function TenantSelect({ tenants, auth }: Props) {
    const t = useTranslation();

    return (
        <>
            <Head title={t('tenant_select.title')} />

            <div className="text-foreground flex w-full items-center justify-between">
                <p className="text-h4 font-extrabold">
                    {t('tenant_select.title')} — {auth.user.name}
                </p>
                <Link
                    href={logout()}
                    as="button"
                    onClick={clearAllMoveCarts}
                    className="text-[13px] hover:underline"
                >
                    {t('tenant_select.logout')}
                </Link>
            </div>

            {tenants.length === 0 ? (
                <div className="bg-surface border-divider text-foreground w-full border px-4 py-3.5">
                    <p className="text-sm font-semibold">
                        {t('tenant_select.empty_title')}
                    </p>
                    <p className="text-foreground/65 mt-1 text-xs">
                        {t('tenant_select.empty_message')}
                    </p>
                </div>
            ) : (
                tenants.map((option) => (
                    <div
                        key={option.id}
                        className="bg-surface border-divider flex w-full items-center justify-between border px-4 py-3.5"
                    >
                        <div className="flex items-center gap-3">
                            <div
                                className={`text-background flex size-11 shrink-0 items-center justify-center font-mono text-base font-bold ${TENANT_CODE_CLASS[option.code] ?? 'bg-tenant-sy'}`}
                            >
                                {option.code}
                            </div>
                            <div className="text-foreground flex flex-col gap-0.5">
                                <p className="text-sm font-semibold">
                                    {option.name}
                                </p>
                                <p className="text-foreground/65 text-xs">
                                    {capitalize(option.type)}
                                    {option.role_name
                                        ? ` · ${t('tenant_select.role_prefix')}: ${option.role_name}`
                                        : null}
                                </p>
                            </div>
                        </div>
                        <Form {...store.form()} onSuccess={clearAllMoveCarts}>
                            {({ processing }) => (
                                <>
                                    <input
                                        type="hidden"
                                        name="tenant_id"
                                        value={option.id}
                                    />
                                    <Button
                                        type="submit"
                                        disabled={processing}
                                        data-test={`tenant-enter-${option.code}`}
                                        className="text-h4 h-auto font-extrabold shadow-none"
                                    >
                                        {processing && <Spinner />}
                                        {t('tenant_select.enter')}
                                    </Button>
                                </>
                            )}
                        </Form>
                    </div>
                ))
            )}
        </>
    );
}
