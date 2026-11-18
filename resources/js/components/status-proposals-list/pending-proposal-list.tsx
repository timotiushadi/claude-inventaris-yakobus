import {
    OutOfRangeNotice,
    useRememberListRows,
} from '@/components/deferred-list';
import type {
    Paginated,
    PendingProposalRow,
} from '@/components/follow-ups/types';
import { PaginationBar } from '@/components/pagination-bar';
import { PendingProposalCards } from '@/components/status-proposals-list/pending-proposal-cards';
import type { PendingProposalCan } from '@/components/status-proposals-list/pending-proposal-parts';
import { PendingProposalTable } from '@/components/status-proposals-list/pending-proposal-table';
import { useIsMobileShell } from '@/hooks/use-mobile-shell';
import { useTranslation } from '@/lib/translations';

/**
 * Isi daftar usulan menunggu; HANYA dirender sesudah `pending_proposals` tiba (anak `DeferredList`). SATU cabang tata letak
 * lewat `useIsMobileShell()`: tabel di desktop, kartu di ponsel.
 */
export function PendingProposalList({
    proposals,
    can,
}: {
    proposals: Paginated<PendingProposalRow> | undefined;
    can: PendingProposalCan;
}) {
    const t = useTranslation();
    const mobile = useIsMobileShell();
    useRememberListRows('pending_proposals', proposals?.data.length ?? 0);

    if (proposals === undefined) {
        return null;
    }

    const pagination = (
        <PaginationBar
            rangeText={t('status_proposal.list.range', {
                from: proposals.from ?? 0,
                to: proposals.to ?? 0,
                total: proposals.total,
            })}
            pageText={t('follow_up.list.page', {
                page: proposals.current_page,
                last: proposals.last_page,
            })}
            prevHref={proposals.prev_url}
            nextHref={proposals.next_url}
            prevLabel={t('follow_up.list.previous')}
            nextLabel={t('follow_up.list.next')}
        />
    );

    if (proposals.data.length === 0 && proposals.total > 0) {
        return (
            <>
                <OutOfRangeNotice />
                {pagination}
            </>
        );
    }

    if (proposals.data.length === 0) {
        return (
            <p className="text-foreground py-8 text-center text-sm">
                {t('status_proposal.list.empty')}
            </p>
        );
    }

    return (
        <>
            {mobile ? (
                <PendingProposalCards rows={proposals.data} can={can} />
            ) : (
                <PendingProposalTable rows={proposals.data} can={can} />
            )}
            {pagination}
        </>
    );
}
