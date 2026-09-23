import { Head, Link } from '@inertiajs/react';
import { TenantIndicator } from '@/components/tenant-indicator';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/lib/translations';

type Props = {
    tenant: { code: string; name: string; role_name: string | null } | null;
    back_to: string;
};

/**
 * SCR-A07 · Tidak Ditemukan (404) — Pola Halaman Pesan (ST-P8). Indikator
 * tenant (tanpa role -- beda dari SCR-A06) hanya tampil bila halaman muncul
 * di dalam sesi yang sudah bertenant (UI Blueprint §0.2); `back_to` sudah
 * dihitung server, perilaku sama seperti SCR-A06 (`App\Support\ErrorPageContext`).
 *
 * Markup mengikuti frame Figma SCR-A07 (file `imqvNls3MUlzaPLksTmrua`, node
 * `42:56`).
 */
export default function NotFound({ tenant, back_to: backTo }: Props) {
    const t = useTranslation();

    return (
        <div className="flex flex-col items-center gap-4 text-center">
            <Head title={t('not_found.title')} />

            <p className="text-accent text-h1 font-extrabold">404</p>

            <p className="text-h4 font-extrabold">{t('not_found.title')}</p>

            <p className="text-body">{t('not_found.message')}</p>

            {tenant && (
                <TenantIndicator code={tenant.code} name={tenant.name} />
            )}

            <Button asChild data-test="not-found-back-button">
                <Link href={backTo}>{t('not_found.back_to_dashboard')}</Link>
            </Button>
        </div>
    );
}
