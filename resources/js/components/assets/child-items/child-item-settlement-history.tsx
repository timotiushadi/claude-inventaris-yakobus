import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatCalendarDate, formatRupiahExact } from '@/lib/format';
import { useTranslation } from '@/lib/translations';
import type { ChildItemSettlement } from './types';

/** Batas baris yang dikirim server (`AssetController::SETTLEMENT_LIMIT`). */
export const SETTLEMENT_LIMIT = 50;

/**
 * Riwayat Penuntasan Item Anak Tipe A: hanya baca, tanpa tombol apa pun
 * (BR-20, S-04: riwayat hanya-tambah). Tabel pada layar lebar, kartu pada
 * ponsel. Bila jumlah baris tepat sebatas kiriman server, ditambahkan
 * keterangan bahwa yang tampil hanya yang terbaru.
 */
export function ChildItemSettlementHistory({
    settlements,
}: {
    settlements: ChildItemSettlement[];
}) {
    const t = useTranslation();

    if (settlements.length === 0) {
        return (
            <p className="text-foreground text-sm">
                {t('child_item.history_empty')}
            </p>
        );
    }

    const cost = (row: ChildItemSettlement) => formatRupiahExact(row.cost);
    const note = (row: ChildItemSettlement) =>
        row.note === null || row.note === '' ? '—' : row.note;

    return (
        <div className="grid gap-3">
            <div className="hidden md:block" data-slot="settlement-table">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>
                                {t('child_item.history_columns.paid_date')}
                            </TableHead>
                            <TableHead>
                                {t('child_item.history_columns.item')}
                            </TableHead>
                            <TableHead>
                                {t('child_item.history_columns.period')}
                            </TableHead>
                            <TableHead>
                                {t('child_item.history_columns.cost')}
                            </TableHead>
                            <TableHead>
                                {t('child_item.history_columns.note')}
                            </TableHead>
                            <TableHead>
                                {t('child_item.history_columns.actor')}
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {settlements.map((row) => (
                            <TableRow key={row.id}>
                                <TableCell>
                                    {formatCalendarDate(row.paid_date)}
                                </TableCell>
                                <TableCell className="font-bold">
                                    {row.name}
                                </TableCell>
                                <TableCell>
                                    {formatCalendarDate(row.period_due_date)}
                                </TableCell>
                                <TableCell>{cost(row)}</TableCell>
                                <TableCell>{note(row)}</TableCell>
                                <TableCell>{row.created_by}</TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>

            <ul className="grid gap-3 md:hidden" data-slot="settlement-cards">
                {settlements.map((row) => (
                    <li
                        key={row.id}
                        className="border-divider flex min-h-11 flex-col gap-1 border-b pb-2.5"
                    >
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <p className="text-foreground text-sm font-bold">
                                {row.name}
                            </p>
                            <p className="text-foreground text-[13px] font-bold">
                                {cost(row)}
                            </p>
                        </div>
                        <p className="text-foreground text-[13px]">
                            {t('child_item.history_columns.paid_date')}:{' '}
                            {formatCalendarDate(row.paid_date)}
                        </p>
                        <p className="text-foreground/70 text-xs">
                            {t('child_item.history_columns.period')}:{' '}
                            {formatCalendarDate(row.period_due_date)}
                        </p>
                        {row.note !== null && row.note !== '' && (
                            <p className="text-foreground text-xs">
                                {row.note}
                            </p>
                        )}
                        <p className="text-foreground/70 text-xs">
                            {row.created_by}
                        </p>
                    </li>
                ))}
            </ul>

            {settlements.length === SETTLEMENT_LIMIT && (
                <p className="text-foreground/70 text-xs">
                    {t('child_item.history_limited')}
                </p>
            )}
        </div>
    );
}
