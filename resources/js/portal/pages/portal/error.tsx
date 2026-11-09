import { useTranslation } from '@/lib/translations';

/**
 * Halaman galat Portal Vendor (ADR-0013 butir 12). Prop PERSIS `{status}`; tanpa tenant, peran,
 * atau tautan kembali. Teks diambil per status dari `lang/id/portal.php`; bila kuncinya tidak ada
 * (status tak dikenal) jatuh ke teks 500.
 */
export default function PortalError({ status }: { status: number }) {
    const t = useTranslation();
    const specificKey = `error.${status}.title`;
    const key = t(specificKey) === specificKey ? 500 : status;

    return (
        <>
            <h1 className="text-h4">{t(`error.${key}.title`)}</h1>
            <p className="text-body text-neutral-700">
                {t(`error.${key}.body`)}
            </p>
        </>
    );
}
