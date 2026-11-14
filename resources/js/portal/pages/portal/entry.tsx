import { useTranslation } from '@/lib/translations';
import { LinkButton } from '../../portal-ui';
import { portalUrls } from '../../portal-urls';

/**
 * SCR-H01 (ADR-0013 butir 8, 14): nama Mitra, nomor PO, dan tautan "Masuk ke Sesi" ke daftar pekerjaan (H02)
 * hanya bila `can_enter`; bila tidak, tombol tidak dirender dan tanpa teks alasan (DA-6.8c-7). Semua teks dari
 * server dirender sebagai teks biasa, tidak pernah sebagai HTML.
 */
export default function PortalEntry({
    mitra_name,
    po_number,
    can_enter,
}: {
    mitra_name: string;
    po_number: string;
    can_enter: boolean;
}) {
    const t = useTranslation();

    return (
        <>
            <h1 className="text-h4">{t('entry.heading')}</h1>
            <dl className="flex flex-col gap-3">
                <div>
                    <dt className="text-label text-neutral-700">
                        {t('entry.mitra_label')}
                    </dt>
                    <dd className="text-body break-words">{mitra_name}</dd>
                </div>
                <div>
                    <dt className="text-label text-neutral-700">
                        {t('entry.po_label')}
                    </dt>
                    <dd className="text-body font-mono break-all">
                        {po_number}
                    </dd>
                </div>
            </dl>
            {can_enter && (
                <LinkButton href={portalUrls.workList}>
                    {t('entry.enter')}
                </LinkButton>
            )}
        </>
    );
}
