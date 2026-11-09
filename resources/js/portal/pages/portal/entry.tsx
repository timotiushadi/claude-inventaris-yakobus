import { useTranslation } from '@/lib/translations';

/**
 * SCR-H01 (ADR-0013 butir 8, 14): nama Mitra, nomor PO, dan tombol "Masuk ke Sesi" yang NONAKTIF
 * beralasan (`aria-disabled`, alasan terlihat) sampai pengerjaan vendor dibangun (6.8). Semua teks
 * dari server dirender sebagai teks biasa, tidak pernah sebagai HTML.
 */
export default function PortalEntry({
    mitra_name,
    po_number,
}: {
    mitra_name: string;
    po_number: string;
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
            <button
                type="button"
                aria-disabled="true"
                aria-describedby="portal-enter-reason"
                className="h-11 cursor-not-allowed bg-neutral-200 px-4 font-semibold text-neutral-600"
            >
                {t('entry.enter')}
            </button>
            <p id="portal-enter-reason" className="text-label text-neutral-700">
                {t('entry.enter_unavailable')}
            </p>
        </>
    );
}
