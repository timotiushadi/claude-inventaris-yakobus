import {
    FollowUpAssetCell,
    FollowUpDetails,
    FollowUpEnteredCell,
    FollowUpHandlingCell,
    FollowUpPoCell,
    FollowUpProposalCell,
    FollowUpRowActions,
    FollowUpSourceCell,
} from '@/components/follow-ups/follow-up-row-parts';
import type { FollowUpCan, FollowUpRow } from '@/components/follow-ups/types';

type Props = {
    rows: FollowUpRow[];
    can: FollowUpCan;
    onClose: (row: FollowUpRow) => void;
};

/** Kartu ponsel (SCR-G11): semua isi tampil langsung, tanpa tombol Rincian dan tanpa menu titik tiga. */
export function FollowUpCards({ rows, can, onClose }: Props) {
    return (
        <ul className="grid gap-3">
            {rows.map((row) => (
                <li
                    key={row.id}
                    className="border-divider grid gap-2.5 border-b pb-3"
                >
                    <FollowUpAssetCell
                        row={row}
                        canViewAsset={can.view_asset}
                    />
                    <FollowUpSourceCell row={row} />
                    <FollowUpProposalCell row={row} />
                    <FollowUpPoCell
                        row={row}
                        canViewPurchaseOrder={can.view_purchase_order}
                    />
                    <FollowUpEnteredCell row={row} />
                    <FollowUpHandlingCell row={row} />
                    <FollowUpDetails row={row} />
                    <FollowUpRowActions row={row} can={can} onClose={onClose} />
                </li>
            ))}
        </ul>
    );
}
