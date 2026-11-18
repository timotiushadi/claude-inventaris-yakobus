import { Head } from '@inertiajs/react';
import StatusProposalListController from '@/actions/App/Http/Controllers/Maintenance/StatusProposalListController';
import { DeferredList } from '@/components/deferred-list';
import type { PendingProposalsPageProps } from '@/components/follow-ups/types';
import { PendingProposalList } from '@/components/status-proposals-list/pending-proposal-list';
import { useTranslation } from '@/lib/translations';

/**
 * Usulan Status Vendor lintas PO (IA 7.5, `status-proposals.index`), checkpoint 6.10b. Layar BACA-SAJA: hanya usulan yang
 * menunggu di tenant aktif; Setujui dan Tolak tetap di tab Usulan Status Detail PO (tautan "Lihat usulan"). Tanpa catatan
 * vendor atau keputusan dan tanpa foto (server tidak mengirimnya). Baris dimuat tertunda.
 */
export default function StatusProposalsIndex({
    pending_proposals: proposals,
    can,
}: PendingProposalsPageProps) {
    const t = useTranslation();

    return (
        <>
            <Head title={t('status_proposal.list.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <h1 className="text-h5 text-foreground font-extrabold">
                    {t('status_proposal.list.title')}
                </h1>

                <p
                    role="note"
                    className="bg-surface text-foreground px-3 py-2.5 text-[13px]"
                >
                    {t('status_proposal.list.note')}
                </p>

                <DeferredList data="pending_proposals">
                    <PendingProposalList proposals={proposals} can={can} />
                </DeferredList>
            </div>
        </>
    );
}

StatusProposalsIndex.layout = {
    breadcrumbs: [
        {
            titleKey: 'status_proposal.list.title',
            href: StatusProposalListController.index(),
        },
    ],
};
