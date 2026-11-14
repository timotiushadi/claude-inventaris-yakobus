import { TriangleAlert } from 'lucide-react';
import { useTranslation } from '@/lib/translations';
import { LinkButton, TextLink } from '../../portal-ui';
import { useStateLabel } from '../../portal-state';
import { portalUrls } from '../../portal-urls';

type Row = {
    asset_number: string;
    name: string;
    brand: string | null;
    model: string | null;
    room: string;
    state: string;
    is_unrepairable: boolean;
};

type Props = {
    po_number: string;
    subject: string | null;
    counts: {
        total: number;
        not_started: number;
        in_progress: number;
        finished: number;
    };
    items: Row[];
};

/**
 * SCR-H02 (checkpoint 6.8c, ADR-0013 butir 14): daftar aset PO untuk vendor. Tautan ke H04 HANYA untuk baris
 * berjalan atau selesai (Mulai hanya dari H04 yang dicapai lewat H03, Q-6.8-7). Keadaan dan penanda URGENT
 * berupa teks (bukan `StatusBadge`, bukan amber). Tidak ada nama tenant, harga, atau id di halaman ini.
 */
export default function PortalWorkList({
    po_number,
    subject,
    counts,
    items,
}: Props) {
    const t = useTranslation();
    const stateLabel = useStateLabel();
    const worked = counts.in_progress + counts.finished;

    return (
        <>
            <header className="flex flex-col gap-1">
                <p className="text-label text-neutral-700">
                    {t('work_list.po_label')}
                </p>
                <h1 className="text-h4 font-mono break-all">{po_number}</h1>
                {subject !== null && (
                    <p className="text-body break-words">{subject}</p>
                )}
            </header>

            <p className="text-body font-semibold">
                {t('work_list.progress', {
                    finished: counts.finished,
                    total: counts.total,
                })}
            </p>

            <div className="flex flex-col gap-2">
                <LinkButton href={portalUrls.scan}>
                    {t('work_list.start_scan')}
                </LinkButton>
                <TextLink href={portalUrls.submit}>
                    {t('work_list.submit')}
                </TextLink>
            </div>

            {worked === 0 && (
                <p role="status" className="bg-surface px-3 py-2.5 text-[13px]">
                    {t('work_list.empty')}
                </p>
            )}

            <ul className="flex flex-col">
                {items.map((row) => {
                    const detail = (
                        <>
                            <span className="text-body font-mono font-semibold break-all">
                                {row.asset_number}
                            </span>
                            <span className="text-body break-words">
                                {row.name}
                            </span>
                            {(row.brand !== null || row.model !== null) && (
                                <span className="text-label break-words text-neutral-700">
                                    {[row.brand, row.model]
                                        .filter((part) => part !== null)
                                        .join(' · ')}
                                </span>
                            )}
                            <span className="text-label break-words text-neutral-700">
                                {row.room}
                            </span>
                            <span className="text-label flex flex-wrap items-center gap-x-3 gap-y-1 font-semibold">
                                <span>{stateLabel(row.state)}</span>
                                {row.is_unrepairable && (
                                    <span className="inline-flex items-center gap-1">
                                        <TriangleAlert
                                            aria-hidden="true"
                                            className="size-4"
                                        />
                                        {t('work_list.urgent')}
                                    </span>
                                )}
                            </span>
                        </>
                    );
                    const linked =
                        row.state === 'in_progress' || row.state === 'finished';

                    return (
                        <li
                            key={row.asset_number}
                            className="border-divider border-b last:border-b-0"
                        >
                            {linked ? (
                                <TextLink
                                    href={portalUrls.item(row.asset_number)}
                                    className="w-full min-w-0 flex-col items-start gap-1 py-3 no-underline"
                                >
                                    {detail}
                                </TextLink>
                            ) : (
                                <div className="flex min-w-0 flex-col gap-1 py-3">
                                    {detail}
                                </div>
                            )}
                        </li>
                    );
                })}
            </ul>
        </>
    );
}
