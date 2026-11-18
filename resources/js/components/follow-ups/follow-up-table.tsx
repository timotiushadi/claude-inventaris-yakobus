import { Fragment, useState } from 'react';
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
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useTranslation } from '@/lib/translations';

type Props = {
    rows: FollowUpRow[];
    can: FollowUpCan;
    onClose: (row: FollowUpRow) => void;
};

const COLUMNS = 7;

/**
 * Tabel desktop (SCR-G11). Urutan baris = urutan server. Catatan dan rincian keputusan disembunyikan di balik tombol
 * Rincian (baris lebar penuh); keadaan buka-tutup hanya di klien.
 */
export function FollowUpTable({ rows, can, onClose }: Props) {
    const t = useTranslation();
    const [expanded, setExpanded] = useState<ReadonlySet<string>>(new Set());

    const toggle = (id: string) =>
        setExpanded((current) => {
            const next = new Set(current);

            if (next.has(id)) {
                next.delete(id);
            } else {
                next.add(id);
            }

            return next;
        });

    return (
        <Table>
            <caption className="sr-only">{t('follow_up.list.caption')}</caption>
            <TableHeader>
                <TableRow>
                    <TableHead>{t('follow_up.columns.asset')}</TableHead>
                    <TableHead>{t('follow_up.columns.source')}</TableHead>
                    <TableHead>{t('follow_up.columns.proposal')}</TableHead>
                    <TableHead>{t('follow_up.columns.po')}</TableHead>
                    <TableHead>{t('follow_up.columns.entered')}</TableHead>
                    <TableHead>{t('follow_up.columns.handling')}</TableHead>
                    <TableHead>{t('follow_up.columns.actions')}</TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {rows.map((row) => {
                    const open = expanded.has(row.id);
                    const detailsId = `follow-up-details-${row.id}`;

                    return (
                        <Fragment key={row.id}>
                            <TableRow>
                                <TableCell>
                                    <FollowUpAssetCell
                                        row={row}
                                        canViewAsset={can.view_asset}
                                    />
                                </TableCell>
                                <TableCell>
                                    <FollowUpSourceCell row={row} />
                                </TableCell>
                                <TableCell>
                                    <FollowUpProposalCell row={row} />
                                </TableCell>
                                <TableCell>
                                    <FollowUpPoCell
                                        row={row}
                                        canViewPurchaseOrder={
                                            can.view_purchase_order
                                        }
                                    />
                                </TableCell>
                                <TableCell>
                                    <FollowUpEnteredCell row={row} />
                                </TableCell>
                                <TableCell>
                                    <div className="grid justify-items-start gap-1">
                                        <FollowUpHandlingCell row={row} />
                                        <Button
                                            type="button"
                                            variant="outline"
                                            aria-expanded={open}
                                            aria-controls={detailsId}
                                            onClick={() => toggle(row.id)}
                                            className="min-h-11"
                                        >
                                            {t('follow_up.row.details')}
                                            <span className="sr-only">
                                                {t(
                                                    'follow_up.row.details_for',
                                                    {
                                                        asset: row.asset
                                                            .asset_number,
                                                    },
                                                )}
                                            </span>
                                        </Button>
                                    </div>
                                </TableCell>
                                <TableCell>
                                    <FollowUpRowActions
                                        row={row}
                                        can={can}
                                        onClose={onClose}
                                    />
                                </TableCell>
                            </TableRow>
                            {open && (
                                <TableRow>
                                    <TableCell colSpan={COLUMNS}>
                                        <div
                                            id={detailsId}
                                            role="region"
                                            aria-label={t(
                                                'follow_up.row.details_for',
                                                {
                                                    asset: row.asset
                                                        .asset_number,
                                                },
                                            )}
                                            className="bg-surface px-3 py-2.5"
                                        >
                                            <FollowUpDetails row={row} />
                                        </div>
                                    </TableCell>
                                </TableRow>
                            )}
                        </Fragment>
                    );
                })}
            </TableBody>
        </Table>
    );
}
