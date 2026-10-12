import { Link } from '@inertiajs/react';
import { useState } from 'react';
import AssetController from '@/actions/App/Http/Controllers/Assets/AssetController';
import { InternalBorrowerTag } from '@/components/loans/internal-borrower-tag';
import { LoanDue } from '@/components/loans/loan-due';
import { LoanReturnDialog } from '@/components/loans/loan-return-dialog';
import type { LoanBorrower, LoanStateValue } from '@/components/loans/types';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatCalendarDate } from '@/lib/format';
import { useTranslation } from '@/lib/translations';

/** Satu baris Daftar Peminjaman Aktif (SCR-F05), hanya peminjaman terbuka. */
export type LoanListRow = {
    id: string | number;
    asset: { id: string; asset_number: string; name: string };
    borrower: LoanBorrower;
    loan_date: string;
    planned_return_date: string;
    note: string | null;
    state: LoanStateValue;
    days_overdue: number | null;
    days_remaining: number | null;
};

type Props = {
    rows: LoanListRow[];
    /** `can.view_asset`: nomor aset menjadi tautan ke Detail Aset. */
    canViewAsset: boolean;
    /** `can.return`: tombol Catat Pengembalian dirender. */
    canReturn: boolean;
};

function AssetCell({
    row,
    canViewAsset,
}: {
    row: LoanListRow;
    canViewAsset: boolean;
}) {
    const content = (
        <>
            <span className="block font-mono text-xs">
                {row.asset.asset_number}
            </span>
            <span className="block text-sm">{row.asset.name}</span>
        </>
    );

    return canViewAsset ? (
        <Link
            href={AssetController.show(row.asset.id)}
            className="inline-block min-h-11 underline-offset-2 hover:underline md:min-h-0"
        >
            {content}
        </Link>
    ) : (
        <span>{content}</span>
    );
}

function ReturnButton({
    row,
    onOpen,
}: {
    row: LoanListRow;
    onOpen: (row: LoanListRow) => void;
}) {
    const t = useTranslation();

    return (
        <Button
            type="button"
            variant="outline"
            aria-label={t('loan_active.return_label', {
                number: row.asset.asset_number,
            })}
            onClick={() => onOpen(row)}
            className="min-h-11"
        >
            {t('asset_loan.return_trigger')}
        </Button>
    );
}

/**
 * Tabel Daftar Peminjaman Aktif (SCR-F05, checkpoint 5.4b), hanya-tambah
 * (BR-20, S-04): tidak ada tombol ubah, hapus, atau menu tiga titik; satu-satunya
 * tombol adalah Catat Pengembalian bagi pemegang `asset.loan.record`. Di desktop
 * berupa tabel; di ponsel menjadi kartu vertikal, tidak pernah tabel yang digulir
 * menyamping (FOUNDATION §7). Sisa/terlambat memakai angka hari dari server
 * (`LoanTiming`); chip terlambat adalah varian chip kondisi. Peminjaman yang
 * dikembalikan dibekukan saat tombol ditekan, jadi ringkasan dialog tidak ikut
 * berubah bila daftar dimuat ulang.
 */
export function LoanTable({ rows, canViewAsset, canReturn }: Props) {
    const t = useTranslation();
    const [target, setTarget] = useState<LoanListRow | null>(null);

    return (
        <>
            {target && (
                <LoanReturnDialog
                    open
                    onOpenChange={(open) => {
                        if (!open) {
                            setTarget(null);
                        }
                    }}
                    assetId={target.asset.id}
                    assetNumber={target.asset.asset_number}
                    loan={target}
                />
            )}

            <div className="hidden md:block">
                <Table>
                    <caption className="sr-only">
                        {t('loan_active.caption')}
                    </caption>
                    <TableHeader>
                        <TableRow>
                            <TableHead>
                                {t('loan_active.columns.asset')}
                            </TableHead>
                            <TableHead>
                                {t('loan_active.columns.borrower')}
                            </TableHead>
                            <TableHead>
                                {t('loan_active.columns.institution')}
                            </TableHead>
                            <TableHead>
                                {t('loan_active.columns.loan_date')}
                            </TableHead>
                            <TableHead>
                                {t('loan_active.columns.planned_return_date')}
                            </TableHead>
                            <TableHead>
                                {t('loan_active.columns.due')}
                            </TableHead>
                            {canReturn && (
                                <TableHead>
                                    {t('loan_active.columns.actions')}
                                </TableHead>
                            )}
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {rows.map((row) => (
                            <TableRow key={row.id}>
                                <TableCell>
                                    <AssetCell
                                        row={row}
                                        canViewAsset={canViewAsset}
                                    />
                                </TableCell>
                                <TableCell>
                                    {row.borrower.name}
                                    <InternalBorrowerTag
                                        internalTenant={
                                            row.borrower.internal_tenant
                                        }
                                        className="block"
                                    />
                                </TableCell>
                                <TableCell>
                                    {row.borrower.institution}
                                </TableCell>
                                <TableCell className="whitespace-nowrap">
                                    {formatCalendarDate(row.loan_date)}
                                </TableCell>
                                <TableCell className="whitespace-nowrap">
                                    {formatCalendarDate(
                                        row.planned_return_date,
                                    )}
                                </TableCell>
                                <TableCell>
                                    <LoanDue
                                        state={row.state}
                                        daysOverdue={row.days_overdue}
                                        daysRemaining={row.days_remaining}
                                    />
                                </TableCell>
                                {canReturn && (
                                    <TableCell>
                                        <ReturnButton
                                            row={row}
                                            onOpen={setTarget}
                                        />
                                    </TableCell>
                                )}
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>

            <ul className="grid gap-3 md:hidden">
                {rows.map((row) => (
                    <li
                        key={row.id}
                        className="border-divider grid min-h-11 gap-1.5 border-b pb-2.5"
                    >
                        <AssetCell row={row} canViewAsset={canViewAsset} />
                        <div>
                            <LoanDue
                                state={row.state}
                                daysOverdue={row.days_overdue}
                                daysRemaining={row.days_remaining}
                            />
                        </div>
                        <p className="text-foreground text-[13px] font-bold">
                            {t('movement_history.loan.borrower', {
                                name: row.borrower.name,
                                institution: row.borrower.institution,
                            })}
                            <InternalBorrowerTag
                                internalTenant={row.borrower.internal_tenant}
                                className="mt-0.5 block font-normal"
                            />
                        </p>
                        <p className="text-foreground/70 text-xs">
                            {t('movement_history.loan.loan_date', {
                                date: formatCalendarDate(row.loan_date),
                            })}
                            {' · '}
                            {t('movement_history.loan.planned', {
                                date: formatCalendarDate(
                                    row.planned_return_date,
                                ),
                            })}
                        </p>
                        {canReturn && (
                            <div>
                                <ReturnButton row={row} onOpen={setTarget} />
                            </div>
                        )}
                    </li>
                ))}
            </ul>
        </>
    );
}
