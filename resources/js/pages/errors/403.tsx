import { Head, Link } from '@inertiajs/react';
import { TenantIndicator } from '@/components/tenant-indicator';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/lib/translations';

type Props = {
    tenant: { code: string; name: string; role_name: string | null } | null;
    back_to: string;
};

/**
 * SCR-A06 · Tanpa Wewenang (403) — Pola Halaman Pesan (ST-P8). Indikator
 * tenant + role hanya tampil bila halaman muncul di dalam sesi yang sudah
 * bertenant (UI Blueprint §0.2); `back_to` sudah dihitung server (Dashboard
 * bila tenant aktif ada, atau Pemilihan Tenant bila belum -- lihat
 * `App\Support\ErrorPageContext`).
 *
 * Markup mengikuti frame Figma SCR-A06 (file `imqvNls3MUlzaPLksTmrua`, node
 * `42:45`).
 */
export default function Forbidden({ tenant, back_to: backTo }: Props) {
    const t = useTranslation();

    return (
        <div className="flex flex-col items-center gap-4 text-center">
            <Head title={t('forbidden.title')} />

            <p className="text-accent text-h1 font-extrabold">403</p>

            <p className="text-h4 font-extrabold">{t('forbidden.title')}</p>

            <p className="text-body">{t('forbidden.message')}</p>

            {tenant && (
                <div className="flex flex-col items-center gap-1.5">
                    <TenantIndicator code={tenant.code} name={tenant.name} />
                    {tenant.role_name && (
                        <p className="text-label text-foreground/65">
                            {t('tenant_select.role_prefix')}:{' '}
                            {tenant.role_name}
                        </p>
                    )}
                </div>
            )}

            <Button asChild data-test="forbidden-back-button">
                <Link href={backTo}>{t('forbidden.back_to_dashboard')}</Link>
            </Button>
        </div>
    );
}
