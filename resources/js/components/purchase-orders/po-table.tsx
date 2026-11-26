import { Link } from '@inertiajs/react';
import PurchaseOrderScreenController from '@/actions/App/Http/Controllers/PurchaseOrders/PurchaseOrderScreenController';
import type { PoPaymentStatus } from '@/components/purchase-orders/types';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatRupiahExact } from '@/lib/format';
import { useTranslation } from '@/lib/translations';

/** Satu baris Daftar PO (SCR-G03): persis daftar putih `PurchaseOrderRowPayload`. */
export type PurchaseOrderRow = {
    id: string;
    po_number: string;
    po_type: string;
    status: string;
    mitra_name: string;
    /** Perihal (6.6c); null untuk PO lama. */
    subject: string | null;
    asset_count: number;
    /** String desimal dari server (`PurchaseOrderRules::sumTotals`); tidak pernah diubah ke angka di klien. */
    total_value: string;
    number_year: number;
    /** Status pembayaran (6.11d): kunci HANYA ada bagi pemegang `po.payment.view`; null = tidak berlaku (Draft atau Dibatalkan tanpa pembayaran). */
    payment_status?: PoPaymentStatus | null;
};

/**
 * Daftar PO (SCR-G03, checkpoint 6.5b, DA-9): tabel di `md` ke atas, kartu vertikal di bawahnya (tidak pernah tabel
 * yang digulir menyamping, FOUNDATION §7). Status dan jenis berupa teks biasa (DA-3), bukan badge. Nilai lewat
 * `formatRupiahExact` (string, tanpa `Number`).
 */
export function PurchaseOrderTable({ rows }: { rows: PurchaseOrderRow[] }) {
    const t = useTranslation();
    // Kolom Pembayaran hanya ada bila server mengirim `payment_status` (pemegang `po.payment.view`); teks biasa, bukan badge.
    const showPayment = rows.some((row) => row.payment_status !== undefined);
    const paymentText = (row: PurchaseOrderRow) =>
        row.payment_status === undefined || row.payment_status === null
            ? t('purchase_order_payment.status.none')
            : t(`purchase_order_payment.status.${row.payment_status}`);

    return (
        <>
            <div className="hidden md:block">
                <Table>
                    <caption className="sr-only">
                        {t('purchase_order.list.caption')}
                    </caption>
                    <TableHeader>
                        <TableRow>
                            <TableHead>
                                {t('purchase_order.list.columns.number')}
                            </TableHead>
                            <TableHead>
                                {t('purchase_order.list.columns.type')}
                            </TableHead>
                            <TableHead>
                                {t('purchase_order.list.columns.mitra')}
                            </TableHead>
                            <TableHead>
                                {t('purchase_order.list.columns.status')}
                            </TableHead>
                            {showPayment && (
                                <TableHead>
                                    {t('purchase_order.list.columns.payment')}
                                </TableHead>
                            )}
                            <TableHead className="text-right">
                                {t('purchase_order.list.columns.assets')}
                            </TableHead>
                            <TableHead className="text-right">
                                {t('purchase_order.list.columns.value')}
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {rows.map((row) => (
                            <TableRow key={row.id}>
                                <TableCell>
                                    <Link
                                        href={PurchaseOrderScreenController.show(
                                            row.id,
                                        )}
                                        aria-label={t(
                                            'purchase_order.list.open_label',
                                            { number: row.po_number },
                                        )}
                                        className="inline-flex min-h-11 items-center font-mono text-xs font-bold underline underline-offset-2"
                                    >
                                        {row.po_number}
                                    </Link>
                                    {row.subject !== null && (
                                        <p className="text-foreground/70 max-w-xs text-xs">
                                            {row.subject}
                                        </p>
                                    )}
                                </TableCell>
                                <TableCell>
                                    {t(`purchase_order.type.${row.po_type}`)}
                                </TableCell>
                                <TableCell>{row.mitra_name}</TableCell>
                                <TableCell>
                                    {t(`purchase_order.status.${row.status}`)}
                                </TableCell>
                                {showPayment && (
                                    <TableCell>{paymentText(row)}</TableCell>
                                )}
                                <TableCell className="text-right">
                                    {row.asset_count}
                                </TableCell>
                                <TableCell className="text-right whitespace-nowrap">
                                    {formatRupiahExact(row.total_value)}
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>

            <ul className="grid gap-3 md:hidden">
                {rows.map((row) => (
                    <li
                        key={row.id}
                        className="border-divider grid gap-1.5 border-b pb-2.5"
                    >
                        <Link
                            href={PurchaseOrderScreenController.show(row.id)}
                            aria-label={t('purchase_order.list.open_label', {
                                number: row.po_number,
                            })}
                            className="inline-flex min-h-11 items-center font-mono text-xs font-bold underline underline-offset-2"
                        >
                            {row.po_number}
                        </Link>
                        {row.subject !== null && (
                            <p className="text-foreground/70 text-xs">
                                {row.subject}
                            </p>
                        )}
                        <p className="text-foreground text-sm">
                            {row.mitra_name}
                        </p>
                        <p className="text-foreground text-[13px]">
                            {t(`purchase_order.type.${row.po_type}`)}
                            {' · '}
                            {t(`purchase_order.status.${row.status}`)}
                        </p>
                        {showPayment && (
                            <p className="text-foreground text-[13px]">
                                {t('purchase_order.list.columns.payment')}
                                {': '}
                                {paymentText(row)}
                            </p>
                        )}
                        <p className="text-foreground/70 text-xs">
                            {t('purchase_order.list.asset_count', {
                                count: row.asset_count,
                            })}
                            {' · '}
                            {formatRupiahExact(row.total_value)}
                        </p>
                    </li>
                ))}
            </ul>
        </>
    );
}
