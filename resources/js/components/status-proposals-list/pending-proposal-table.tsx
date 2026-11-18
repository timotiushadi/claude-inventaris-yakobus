import type { PendingProposalRow } from '@/components/follow-ups/types';
import {
    PendingAssetCell,
    PendingPoCell,
    PendingSessionCell,
    PendingStatusCell,
} from '@/components/status-proposals-list/pending-proposal-parts';
import type { PendingProposalCan } from '@/components/status-proposals-list/pending-proposal-parts';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useTranslation } from '@/lib/translations';

/** Tabel desktop usulan menunggu (IA 7.5): baca-saja, tanpa tombol keputusan. Urutan = urutan server. */
export function PendingProposalTable({
    rows,
    can,
}: {
    rows: PendingProposalRow[];
    can: PendingProposalCan;
}) {
    const t = useTranslation();

    return (
        <Table>
            <caption className="sr-only">
                {t('status_proposal.list.caption')}
            </caption>
            <TableHeader>
                <TableRow>
                    <TableHead>{t('follow_up.columns.asset')}</TableHead>
                    <TableHead>{t('status_proposal.list.status')}</TableHead>
                    <TableHead>{t('status_proposal.list.session')}</TableHead>
                    <TableHead>{t('follow_up.columns.po')}</TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {rows.map((row) => (
                    <TableRow key={row.id}>
                        <TableCell>
                            <PendingAssetCell
                                row={row}
                                canViewAsset={can.view_asset}
                            />
                        </TableCell>
                        <TableCell>
                            <PendingStatusCell row={row} />
                        </TableCell>
                        <TableCell>
                            <PendingSessionCell row={row} />
                        </TableCell>
                        <TableCell>
                            <PendingPoCell
                                row={row}
                                canViewPurchaseOrder={can.view_purchase_order}
                            />
                        </TableCell>
                    </TableRow>
                ))}
            </TableBody>
        </Table>
    );
}
