import { useId } from 'react';
import { Button } from '@/components/ui/button';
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
import { DueMarker } from './due-marker';
import type { ChildItemA } from './types';

type Props = {
    items: ChildItemA[];
    /** `can.manage_child_items`: false = tidak ada tombol sama sekali (data tetap terbaca). */
    canManage: boolean;
    /** Aset dipegang proses resminya: tombol tampil tetapi nonaktif beralasan (S-01). */
    locked: boolean;
    /** Id panel alasan terkunci, dirujuk `aria-describedby` tombol saat terkunci. */
    lockedReasonId: string;
    onSettle: (item: ChildItemA) => void;
    onEdit: (item: ChildItemA) => void;
};

/**
 * Daftar Kewajiban Berjadwal (Item Anak Tipe A, FR-07): tabel pada layar
 * lebar, kartu pada ponsel (keduanya ada di DOM; tampilan diatur CSS).
 * Tombol Tuntaskan memakai `aria-disabled` supaya tetap dapat difokus dan
 * alasannya terbaca (pola `AssetStatusChangeTrigger`): terkunci lebih
 * diutamakan, lalu nonaktif, lalu selesai. Ubah tetap ada untuk kewajiban
 * nonaktif atau selesai, kecuali aset terkunci.
 */
export function ChildItemList({
    items,
    canManage,
    locked,
    lockedReasonId,
    onSettle,
    onEdit,
}: Props) {
    const t = useTranslation();
    const uid = useId();

    const interval = (item: ChildItemA): string => {
        if (item.interval_type === null) {
            return '—';
        }

        return t(`child_item.interval.${item.interval_type}`, {
            count: item.interval_value ?? '',
        });
    };

    const basis = (item: ChildItemA): string =>
        item.interval_type === null ||
        item.interval_type === 'once' ||
        item.interval_basis === null
            ? '—'
            : t(`child_item.basis.${item.interval_basis}`);

    const cost = (item: ChildItemA): string =>
        formatRupiahExact(item.last_cost);

    const marker = (item: ChildItemA) => (
        <DueMarker
            state={item.due_state}
            days={item.due_days}
            isActive={item.is_active}
            isFinished={item.is_finished}
        />
    );

    /**
     * Tombol Tuntaskan dan Ubah satu kewajiban. `view` membuat id alasan unik
     * karena tabel dan kartu sama-sama ada di DOM. Alasan Tuntaskan diblokir
     * tampil sebagai teks kecil terlihat di bawah tombol (pola
     * `AssetStatusChangeTrigger`), bukan hanya untuk pembaca layar.
     */
    const actions = (item: ChildItemA, view: 'table' | 'card') => {
        if (!canManage) {
            return null;
        }

        const settleReason = locked
            ? t('child_item.actions.settle_blocked_locked')
            : item.is_finished
              ? t('child_item.actions.settle_blocked_finished')
              : !item.is_active
                ? t('child_item.actions.settle_blocked_inactive')
                : null;
        const settleBlocked = settleReason !== null;
        const settleReasonId = `${uid}-${item.id}-settle-reason-${view}`;

        return (
            <div className="grid max-w-56 justify-items-start gap-1">
                <div className="flex flex-wrap items-center gap-2">
                    <Button
                        type="button"
                        size="sm"
                        aria-disabled={settleBlocked}
                        aria-describedby={
                            settleBlocked ? settleReasonId : undefined
                        }
                        aria-label={t('child_item.actions.settle_for', {
                            name: item.name,
                        })}
                        onClick={() => {
                            if (!settleBlocked) {
                                onSettle(item);
                            }
                        }}
                        className="aria-disabled:hover:bg-primary min-h-11 aria-disabled:opacity-45"
                    >
                        {t('child_item.actions.settle')}
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        aria-disabled={locked}
                        aria-describedby={locked ? lockedReasonId : undefined}
                        aria-label={t('child_item.actions.edit_for', {
                            name: item.name,
                        })}
                        onClick={() => {
                            if (!locked) {
                                onEdit(item);
                            }
                        }}
                        className="min-h-11 aria-disabled:opacity-45"
                    >
                        {t('child_item.actions.edit')}
                    </Button>
                </div>
                {settleBlocked && (
                    <p
                        id={settleReasonId}
                        className="text-foreground/70 text-xs"
                    >
                        {settleReason}
                    </p>
                )}
            </div>
        );
    };
    return (
        <>
            <div className="hidden md:block" data-slot="child-item-table">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>
                                {t('child_item.columns.name')}
                            </TableHead>
                            <TableHead>
                                {t('child_item.columns.interval')}
                            </TableHead>
                            <TableHead>
                                {t('child_item.columns.basis')}
                            </TableHead>
                            <TableHead>
                                {t('child_item.columns.due_date')}
                            </TableHead>
                            <TableHead>
                                {t('child_item.columns.paid_date')}
                            </TableHead>
                            <TableHead>
                                {t('child_item.columns.next_due_date')}
                            </TableHead>
                            <TableHead>
                                {t('child_item.columns.cost')}
                            </TableHead>
                            <TableHead>
                                {t('child_item.columns.marker')}
                            </TableHead>
                            {canManage && (
                                <TableHead>
                                    {t('child_item.columns.actions')}
                                </TableHead>
                            )}
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {items.map((item) => (
                            <TableRow key={item.id}>
                                <TableCell className="font-bold">
                                    {item.name}
                                </TableCell>
                                <TableCell>{interval(item)}</TableCell>
                                <TableCell>{basis(item)}</TableCell>
                                <TableCell>
                                    {formatCalendarDate(item.due_date)}
                                </TableCell>
                                <TableCell>
                                    {formatCalendarDate(item.paid_date)}
                                </TableCell>
                                <TableCell>
                                    {formatCalendarDate(item.next_due_date)}
                                </TableCell>
                                <TableCell>{cost(item)}</TableCell>
                                <TableCell>{marker(item)}</TableCell>
                                {canManage && (
                                    <TableCell>
                                        {actions(item, 'table')}
                                    </TableCell>
                                )}
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>

            <ul className="grid gap-3 md:hidden" data-slot="child-item-cards">
                {items.map((item) => (
                    <li
                        key={item.id}
                        className="border-divider flex min-h-11 flex-col gap-2 border-b pb-3"
                    >
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <p className="text-foreground text-sm font-bold">
                                {item.name}
                            </p>
                            {marker(item)}
                        </div>
                        <dl className="grid gap-1 text-[13px]">
                            {(
                                [
                                    ['interval', interval(item)],
                                    [
                                        'due_date',
                                        formatCalendarDate(item.due_date),
                                    ],
                                    [
                                        'paid_date',
                                        formatCalendarDate(item.paid_date),
                                    ],
                                    [
                                        'next_due_date',
                                        formatCalendarDate(item.next_due_date),
                                    ],
                                    ['cost', cost(item)],
                                ] as const
                            ).map(([column, value]) => (
                                <div
                                    key={column}
                                    className="flex justify-between gap-3"
                                >
                                    <dt className="text-foreground/70">
                                        {t(`child_item.columns.${column}`)}
                                    </dt>
                                    <dd className="text-foreground text-right">
                                        {value}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                        {actions(item, 'card')}
                    </li>
                ))}
            </ul>
        </>
    );
}
