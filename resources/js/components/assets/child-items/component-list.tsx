import { useId } from 'react';
import { StatusBadge } from '@/components/assets/status-badge';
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
import type { ChildItemB } from './types';

type Props = {
    items: ChildItemB[];
    /** `can.manage_child_items`: false = tidak ada tombol sama sekali (data tetap terbaca). */
    canManage: boolean;
    /** Aset dipegang proses resminya: tombol tampil tetapi nonaktif beralasan (S-01). */
    locked: boolean;
    /** Id panel alasan terkunci, dirujuk `aria-describedby` tombol saat terkunci. */
    lockedReasonId: string;
    onChangeStatus: (item: ChildItemB) => void;
    onEdit: (item: ChildItemB) => void;
};

/**
 * Daftar Komponen Fisik (Item Anak Tipe B, FR-07): tabel pada layar lebar,
 * kartu pada ponsel (keduanya ada di DOM; tampilan diatur CSS). Tombol memakai
 * `aria-disabled` supaya tetap dapat difokus dan alasannya terbaca: aset
 * terkunci menonaktifkan keduanya; komponen berstatus milik proses
 * menonaktifkan keduanya dengan alasan terlihat di bawah tombol (BR-68, pola
 * `AssetStatusChangeTrigger`).
 */
export function ComponentList({
    items,
    canManage,
    locked,
    lockedReasonId,
    onChangeStatus,
    onEdit,
}: Props) {
    const t = useTranslation();
    const uid = useId();

    const empty = t('asset_detail.empty_value');
    const quantity = (item: ChildItemB) =>
        item.quantity === null ? empty : String(item.quantity);
    const status = (item: ChildItemB) =>
        item.status === null ? empty : <StatusBadge status={item.status} />;

    /** `view` membuat id alasan unik karena tabel dan kartu sama-sama ada di DOM. */
    const actions = (item: ChildItemB, view: 'table' | 'card') => {
        if (!canManage) {
            return null;
        }

        const ownedByProcess = !locked && item.is_status_owned_by_process;
        const blocked = locked || ownedByProcess;
        const reasonId = `${uid}-${item.id}-reason-${view}`;
        // Terkunci menunjuk ke panel alasan bersama; milik proses ke teks di bawah tombol.
        const describedBy = locked
            ? lockedReasonId
            : ownedByProcess
              ? reasonId
              : undefined;

        return (
            <div className="grid max-w-56 justify-items-start gap-1">
                <div className="flex flex-wrap items-center gap-2">
                    <Button
                        type="button"
                        size="sm"
                        aria-disabled={blocked}
                        aria-describedby={describedBy}
                        aria-label={t(
                            'child_item_b.actions.change_status_for',
                            { name: item.name },
                        )}
                        onClick={() => {
                            if (!blocked) {
                                onChangeStatus(item);
                            }
                        }}
                        className="aria-disabled:hover:bg-primary min-h-11 aria-disabled:opacity-45"
                    >
                        {t('child_item_b.actions.change_status')}
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        aria-disabled={blocked}
                        aria-describedby={describedBy}
                        aria-label={t('child_item_b.actions.edit_for', {
                            name: item.name,
                        })}
                        onClick={() => {
                            if (!blocked) {
                                onEdit(item);
                            }
                        }}
                        className="min-h-11 aria-disabled:opacity-45"
                    >
                        {t('child_item_b.actions.edit')}
                    </Button>
                </div>
                {ownedByProcess && (
                    <p id={reasonId} className="text-foreground/70 text-xs">
                        {t('child_item_b.actions.blocked_process_owned')}
                    </p>
                )}
            </div>
        );
    };

    return (
        <>
            <div className="hidden md:block" data-slot="component-table">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>
                                {t('child_item_b.columns.name')}
                            </TableHead>
                            <TableHead>
                                {t('child_item_b.columns.quantity')}
                            </TableHead>
                            <TableHead>
                                {t('child_item_b.columns.unit')}
                            </TableHead>
                            <TableHead>
                                {t('child_item_b.columns.status')}
                            </TableHead>
                            {canManage && (
                                <TableHead>
                                    {t('child_item_b.columns.actions')}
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
                                <TableCell>{quantity(item)}</TableCell>
                                <TableCell>
                                    {item.unit?.name ?? empty}
                                </TableCell>
                                <TableCell>{status(item)}</TableCell>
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

            <ul className="grid gap-3 md:hidden" data-slot="component-cards">
                {items.map((item) => (
                    <li
                        key={item.id}
                        className="border-divider flex min-h-11 flex-col gap-2 border-b pb-3"
                    >
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <p className="text-foreground text-sm font-bold">
                                {item.name}
                            </p>
                            {status(item)}
                        </div>
                        <dl className="grid gap-1 text-[13px]">
                            <div className="flex justify-between gap-3">
                                <dt className="text-foreground/70">
                                    {t('child_item_b.columns.quantity')}
                                </dt>
                                <dd className="text-foreground text-right">
                                    {quantity(item)}
                                </dd>
                            </div>
                            <div className="flex justify-between gap-3">
                                <dt className="text-foreground/70">
                                    {t('child_item_b.columns.unit')}
                                </dt>
                                <dd className="text-foreground text-right">
                                    {item.unit?.name ?? empty}
                                </dd>
                            </div>
                        </dl>
                        {actions(item, 'card')}
                    </li>
                ))}
            </ul>
        </>
    );
}
