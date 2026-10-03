import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatDateTimeWib } from '@/lib/format';
import { useTranslation } from '@/lib/translations';
import type { ComponentStatusHistoryEntry } from './types';

/** Batas baris yang dikirim server (`AssetController::COMPONENT_HISTORY_LIMIT`). */
export const COMPONENT_HISTORY_LIMIT = 50;

/**
 * Riwayat Status Komponen (Item Anak Tipe B): hanya baca, tanpa tombol apa
 * pun (BR-65, S-04: riwayat hanya-tambah). Tabel pada layar lebar, kartu pada
 * ponsel. Bila jumlah baris tepat sebatas kiriman server, ditambahkan
 * keterangan bahwa yang tampil hanya yang terbaru.
 */
export function ComponentStatusHistory({
    history,
}: {
    history: ComponentStatusHistoryEntry[];
}) {
    const t = useTranslation();

    if (history.length === 0) {
        return (
            <p className="text-foreground text-sm">
                {t('child_item_b.history_empty')}
            </p>
        );
    }

    const empty = t('asset_detail.empty_value');
    const when = (row: ComponentStatusHistoryEntry) => (
        <time dateTime={row.created_at}>
            {formatDateTimeWib(row.created_at)}
        </time>
    );
    const transition = (row: ComponentStatusHistoryEntry) =>
        `${row.from_status ?? empty} → ${row.to_status ?? empty}`;
    const note = (row: ComponentStatusHistoryEntry) =>
        row.note === null || row.note === '' ? empty : row.note;

    return (
        <div className="grid gap-3">
            <div
                className="hidden md:block"
                data-slot="component-history-table"
            >
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>
                                {t('child_item_b.history_columns.date')}
                            </TableHead>
                            <TableHead>
                                {t('child_item_b.history_columns.item')}
                            </TableHead>
                            <TableHead>
                                {t('child_item_b.history_columns.transition')}
                            </TableHead>
                            <TableHead>
                                {t('child_item_b.history_columns.actor')}
                            </TableHead>
                            <TableHead>
                                {t('child_item_b.history_columns.note')}
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {history.map((row) => (
                            <TableRow key={row.id}>
                                <TableCell>{when(row)}</TableCell>
                                <TableCell className="font-bold">
                                    {row.name}
                                </TableCell>
                                <TableCell>{transition(row)}</TableCell>
                                <TableCell>{row.created_by}</TableCell>
                                <TableCell>{note(row)}</TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>

            <ul
                className="grid gap-3 md:hidden"
                data-slot="component-history-cards"
            >
                {history.map((row) => (
                    <li
                        key={row.id}
                        className="border-divider flex min-h-11 flex-col gap-1 border-b pb-2.5"
                    >
                        <p className="text-foreground text-sm font-bold">
                            {row.name}
                        </p>
                        <p className="text-foreground text-[13px]">
                            {when(row)} · {transition(row)} · {row.created_by}
                        </p>
                        {row.note !== null && row.note !== '' && (
                            <p className="text-foreground/70 text-xs">
                                {row.note}
                            </p>
                        )}
                    </li>
                ))}
            </ul>

            {history.length === COMPONENT_HISTORY_LIMIT && (
                <p className="text-foreground/70 text-xs">
                    {t('child_item_b.history_limited')}
                </p>
            )}
        </div>
    );
}
