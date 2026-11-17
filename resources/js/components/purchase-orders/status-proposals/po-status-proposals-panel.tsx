import { useId, useRef, useState } from 'react';
import type { MouseEvent } from 'react';
import type { StatusProposalRow } from '@/components/purchase-orders/types';
import { StatusProposalDecisionDialog } from '@/components/purchase-orders/status-proposals/status-proposal-decision-dialog';
import type { DecisionTarget } from '@/components/purchase-orders/status-proposals/status-proposal-decision-dialog';
import { StatusProposalRowCard } from '@/components/purchase-orders/status-proposals/status-proposal-row';
import { useTranslation } from '@/lib/translations';

type Props = {
    order: { id: string };
    /** Baris dari server, urutan server (menunggu dulu); panel hanya MENYARING, tidak mengurutkan. */
    proposals: StatusProposalRow[];
    /** Satu-satunya sumber angka "menunggu" (server); null bila tidak dikirim. */
    pendingCount: number | null;
    canViewAsset: boolean;
};

/**
 * Tab Usulan Status di Detail PO (SCR-G10, checkpoint 6.9c, DA-6.9c-2..9). Satu set DOM kartu (tanpa menu dan tanpa
 * cabang ponsel/desktop); dialog hidup di tingkat panel sebagai saudara daftar dan membekukan id saat dibuka. Klien
 * tidak menghitung angka, tidak mengurutkan, dan tidak menebak boleh-tidaknya aksi (semua dari server).
 */
export function PoStatusProposalsPanel({
    order,
    proposals,
    pendingCount,
    canViewAsset,
}: Props) {
    const t = useTranslation();
    const headingId = useId();
    const pendingHeadingId = useId();
    const historyHeadingId = useId();
    const headingRef = useRef<HTMLHeadingElement>(null);
    const triggerRef = useRef<HTMLElement | null>(null);
    const [target, setTarget] = useState<DecisionTarget | null>(null);
    const [open, setOpen] = useState(false);

    const waiting = proposals.filter((row) => row.decision === 'menunggu');
    const history = proposals.filter((row) => row.decision !== 'menunggu');

    const openDialog = (
        row: StatusProposalRow,
        kind: 'approve' | 'reject',
        event: MouseEvent<HTMLElement>,
    ) => {
        triggerRef.current = event.currentTarget;
        setTarget({
            orderId: order.id,
            proposalId: row.id,
            kind,
            assetNumber: row.asset.asset_number,
            assetName: row.asset.name,
            currentStatus: row.current_status.name,
            proposedStatus: row.proposed_status.name,
        });
        setOpen(true);
    };

    const card = (row: StatusProposalRow) => (
        <StatusProposalRowCard
            key={row.id}
            row={row}
            canViewAsset={canViewAsset}
            onApprove={(event) => openDialog(row, 'approve', event)}
            onReject={(event) => openDialog(row, 'reject', event)}
        />
    );

    return (
        <section aria-labelledby={headingId} className="grid gap-3">
            <h2
                id={headingId}
                ref={headingRef}
                tabIndex={-1}
                className="text-foreground text-sm font-extrabold"
            >
                {t('status_proposal.panel.title')}
            </h2>

            <p
                role="note"
                className="bg-surface text-foreground px-3 py-2.5 text-[13px]"
            >
                {t('status_proposal.panel.intro')}
            </p>

            <h3
                id={pendingHeadingId}
                className="text-foreground text-[13px] font-extrabold"
            >
                {pendingCount === null
                    ? t('status_proposal.panel.pending_heading_plain')
                    : t('status_proposal.panel.pending_heading', {
                          count: pendingCount,
                      })}
            </h3>
            {waiting.length === 0 ? (
                <p className="text-foreground text-sm">
                    {t('status_proposal.panel.pending_empty')}
                </p>
            ) : (
                <ul aria-labelledby={pendingHeadingId} className="grid gap-3">
                    {waiting.map(card)}
                </ul>
            )}

            {history.length > 0 && (
                <>
                    <h3
                        id={historyHeadingId}
                        className="text-foreground text-[13px] font-extrabold"
                    >
                        {t('status_proposal.panel.history_heading')}
                    </h3>
                    <ul
                        aria-labelledby={historyHeadingId}
                        className="grid gap-3"
                    >
                        {history.map(card)}
                    </ul>
                </>
            )}

            {target !== null && (
                <StatusProposalDecisionDialog
                    open={open}
                    onOpenChange={setOpen}
                    target={target}
                    restoreFocusTo={triggerRef}
                    fallbackFocusTo={headingRef}
                />
            )}
        </section>
    );
}
