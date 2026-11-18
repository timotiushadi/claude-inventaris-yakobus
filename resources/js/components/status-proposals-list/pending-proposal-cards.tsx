import type { PendingProposalRow } from '@/components/follow-ups/types';
import {
    PendingAssetCell,
    PendingPoCell,
    PendingSessionCell,
    PendingStatusCell,
} from '@/components/status-proposals-list/pending-proposal-parts';
import type { PendingProposalCan } from '@/components/status-proposals-list/pending-proposal-parts';

/** Kartu ponsel usulan menunggu (IA 7.5): baca-saja. */
export function PendingProposalCards({
    rows,
    can,
}: {
    rows: PendingProposalRow[];
    can: PendingProposalCan;
}) {
    return (
        <ul className="grid gap-3">
            {rows.map((row) => (
                <li
                    key={row.id}
                    className="border-divider grid gap-2.5 border-b pb-3"
                >
                    <PendingAssetCell row={row} canViewAsset={can.view_asset} />
                    <PendingStatusCell row={row} />
                    <PendingSessionCell row={row} />
                    <PendingPoCell
                        row={row}
                        canViewPurchaseOrder={can.view_purchase_order}
                    />
                </li>
            ))}
        </ul>
    );
}
