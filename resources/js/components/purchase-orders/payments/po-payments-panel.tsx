import { useId, useRef, useState } from 'react';
import type { MouseEvent } from 'react';
import { PoPaymentRecordDialog } from '@/components/purchase-orders/payments/po-payment-record-dialog';
import { PoPaymentVoidDialog } from '@/components/purchase-orders/payments/po-payment-void-dialog';
import type { VoidTarget } from '@/components/purchase-orders/payments/po-payment-void-dialog';
import type {
    PoPaymentEntry,
    PoPayments,
} from '@/components/purchase-orders/types';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useIsMobileShell } from '@/hooks/use-mobile-shell';
import {
    formatCalendarDate,
    formatDateTimeWib,
    formatRupiahExact,
} from '@/lib/format';
import { useTranslation } from '@/lib/translations';

type Props = {
    order: { id: string; po_number: string };
    payments: PoPayments;
};

/**
 * Tab Pembayaran di Detail PO (SCR-G13, checkpoint 6.11d). Hanya MEMBACA payload server: klien tidak menghitung uang (total,
 * terbayar, sisa, dan status semuanya string/teks dari server), tidak mengurutkan, dan tidak menebak izin (`can.*`,
 * `record_blocked_reason`, `can_void` baris). Status pembayaran berupa teks biasa (bukan badge). Riwayat hanya-tambah (BR-20, S-04):
 * tidak ada tombol ubah atau hapus; koreksi hanya lewat "Batalkan" yang menambah baris pembatalan. SATU cabang `useIsMobileShell()`
 * (tabel di desktop, kartu di ponsel); kedua dialog hidup di tingkat panel sebagai saudara daftar dan membekukan datanya saat dibuka.
 */
export function PoPaymentsPanel({ order, payments }: Props) {
    const t = useTranslation();
    const mobile = useIsMobileShell();
    const headingId = useId();
    const blockedId = useId();
    const headingRef = useRef<HTMLHeadingElement>(null);
    const recordRef = useRef<HTMLElement | null>(null);
    const voidTriggerRef = useRef<HTMLElement | null>(null);
    const [recordOpen, setRecordOpen] = useState(false);
    const [voidTarget, setVoidTarget] = useState<VoidTarget | null>(null);
    const [voidOpen, setVoidOpen] = useState(false);

    const blocked = payments.record_blocked_reason !== null;
    const showRecord = payments.can.record || blocked;
    const status =
        payments.status === null
            ? t('purchase_order_payment.status.none')
            : t(`purchase_order_payment.status.${payments.status}`);

    const openVoid = (
        entry: PoPaymentEntry,
        event: MouseEvent<HTMLElement>,
    ) => {
        // `can_void` hanya bermakna bila server mengirim batas (limits terisi bagi yang boleh mencatat atau membatalkan).
        if (payments.limits === null) {
            return;
        }

        voidTriggerRef.current = event.currentTarget;
        setVoidTarget({
            orderId: order.id,
            paymentId: entry.id,
            paidOn: entry.paid_on,
            amount: entry.amount,
            expectedEntryCount: payments.expected_entry_count,
            reasonMax: payments.limits.note_max,
        });
        setVoidOpen(true);
    };

    const summary: [string, string][] = [
        [t('purchase_order_payment.panel.status_label'), status],
        [
            t('purchase_order_payment.panel.total_label'),
            formatRupiahExact(payments.total_value),
        ],
        [
            t('purchase_order_payment.panel.paid_label'),
            formatRupiahExact(payments.paid_total),
        ],
        [
            t('purchase_order_payment.panel.remaining_label'),
            formatRupiahExact(payments.remaining),
        ],
    ];

    return (
        <section aria-labelledby={headingId} className="grid gap-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2
                    id={headingId}
                    ref={headingRef}
                    tabIndex={-1}
                    className="text-foreground text-sm font-extrabold"
                >
                    {t('purchase_order_payment.panel.title')}
                </h2>

                {showRecord && (
                    <Button
                        type="button"
                        aria-disabled={!payments.can.record}
                        aria-describedby={blocked ? blockedId : undefined}
                        onClick={(event) => {
                            if (payments.can.record) {
                                recordRef.current = event.currentTarget;
                                setRecordOpen(true);
                            }
                        }}
                        className="aria-disabled:hover:bg-primary min-h-11 aria-disabled:opacity-45"
                    >
                        {t('purchase_order_payment.panel.record')}
                    </Button>
                )}
            </div>

            {blocked && (
                <p
                    id={blockedId}
                    role="note"
                    className="bg-surface text-foreground px-3 py-2.5 text-[13px]"
                >
                    {payments.record_blocked_reason}
                </p>
            )}

            <p
                role="note"
                className="bg-surface text-foreground px-3 py-2.5 text-[13px]"
            >
                {t('purchase_order_payment.panel.intro')}
            </p>

            <dl className="text-foreground grid gap-1 text-[13px] sm:grid-cols-2">
                {summary.map(([label, value]) => (
                    <div key={label} className="flex flex-wrap gap-x-2">
                        <dt className="text-foreground/70">{label}:</dt>
                        <dd className="font-bold break-all">{value}</dd>
                    </div>
                ))}
            </dl>

            {payments.entries.length === 0 ? (
                <p className="text-foreground text-sm">
                    {t(
                        payments.can.record
                            ? 'purchase_order_payment.panel.empty_can'
                            : 'purchase_order_payment.panel.empty',
                    )}
                </p>
            ) : mobile ? (
                <EntryCards
                    entries={payments.entries}
                    onVoid={openVoid}
                    caption={t('purchase_order_payment.panel.caption')}
                />
            ) : (
                <EntryTable entries={payments.entries} onVoid={openVoid} />
            )}

            {payments.can.record && payments.limits !== null && (
                <PoPaymentRecordDialog
                    open={recordOpen}
                    onOpenChange={setRecordOpen}
                    order={order}
                    payments={{
                        expected_entry_count: payments.expected_entry_count,
                        remaining: payments.remaining,
                        limits: payments.limits,
                    }}
                    restoreFocusTo={recordRef}
                />
            )}

            {voidTarget !== null && (
                <PoPaymentVoidDialog
                    open={voidOpen}
                    onOpenChange={setVoidOpen}
                    target={voidTarget}
                    restoreFocusTo={voidTriggerRef}
                    fallbackFocusTo={headingRef}
                />
            )}
        </section>
    );
}

type RowProps = {
    entries: PoPaymentEntry[];
    onVoid: (entry: PoPaymentEntry, event: MouseEvent<HTMLElement>) => void;
};

/** Penanda baris (pola 5.2, S-04): "Dibatalkan" pada baris asal, "Pembatalan" pada baris pembatalan. */
function kindLabel(
    entry: PoPaymentEntry,
    t: ReturnType<typeof useTranslation>,
): string {
    return entry.kind === 'void'
        ? t('purchase_order_payment.panel.kind_void')
        : t('purchase_order_payment.panel.kind_payment');
}

/** Uraian tambahan baris: pembatalan menyebut baris asal (dicari di daftar yang sama), asal yang dibatalkan menyebut alasannya. */
function entryNote(
    entry: PoPaymentEntry,
    entries: PoPaymentEntry[],
    t: ReturnType<typeof useTranslation>,
): string[] {
    const lines: string[] = [];

    if (entry.kind === 'void') {
        const origin = entries.find(
            (candidate) => candidate.id === entry.voids_entry_id,
        );

        if (origin !== undefined) {
            lines.push(
                t('purchase_order_payment.panel.void_of', {
                    date: formatCalendarDate(origin.paid_on),
                    amount: formatRupiahExact(origin.amount),
                }),
            );
        }

        if (entry.note !== null) {
            lines.push(
                t('purchase_order_payment.panel.void_reason', {
                    reason: entry.note,
                }),
            );
        }

        return lines;
    }

    if (entry.note !== null) {
        lines.push(entry.note);
    }

    if (entry.voided && entry.voided_note !== null) {
        lines.push(
            t('purchase_order_payment.panel.voided_reason', {
                reason: entry.voided_note,
            }),
        );
    }

    return lines;
}

function EntryActions({
    entry,
    onVoid,
}: {
    entry: PoPaymentEntry;
    onVoid: RowProps['onVoid'];
}) {
    const t = useTranslation();
    const date = formatCalendarDate(entry.paid_on);

    return (
        <div className="flex flex-wrap items-center gap-2">
            {entry.invoice_url !== null && (
                // Unduh lewat tautan biasa (bukan Link Inertia): server menjawab lampiran.
                <a
                    href={entry.invoice_url}
                    aria-label={t(
                        'purchase_order_payment.panel.invoice_download_label',
                        { date },
                    )}
                    className="text-foreground inline-flex min-h-11 items-center text-[13px] underline underline-offset-2"
                >
                    {t('purchase_order_payment.panel.invoice_download')}
                </a>
            )}
            {entry.can_void && (
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    aria-label={t('purchase_order_payment.panel.void_label', {
                        date,
                        amount: formatRupiahExact(entry.amount),
                    })}
                    onClick={(event) => onVoid(entry, event)}
                    className="min-h-11"
                >
                    {t('purchase_order_payment.panel.void')}
                </Button>
            )}
        </div>
    );
}

function Marker({ entry }: { entry: PoPaymentEntry }) {
    const t = useTranslation();

    return (
        <span className="text-foreground text-xs font-bold">
            {entry.kind === 'void'
                ? kindLabel(entry, t)
                : entry.voided
                  ? t('purchase_order_payment.panel.voided')
                  : kindLabel(entry, t)}
        </span>
    );
}

function Lines({
    entry,
    entries,
}: {
    entry: PoPaymentEntry;
    entries: PoPaymentEntry[];
}) {
    const t = useTranslation();
    const lines = entryNote(entry, entries, t);

    return (
        <>
            {lines.map((line) => (
                <p
                    key={line}
                    className="text-foreground text-[13px] break-words whitespace-pre-line"
                >
                    {line}
                </p>
            ))}
        </>
    );
}

function recorded(
    entry: PoPaymentEntry,
    t: ReturnType<typeof useTranslation>,
): string {
    return entry.created_by_name === null
        ? formatDateTimeWib(entry.created_at)
        : t('purchase_order_payment.panel.recorded_by', {
              time: formatDateTimeWib(entry.created_at),
              name: entry.created_by_name,
          });
}

function EntryTable({ entries, onVoid }: RowProps) {
    const t = useTranslation();
    const empty = t('purchase_order_payment.panel.empty_value');

    return (
        <Table>
            <caption className="sr-only">
                {t('purchase_order_payment.panel.caption')}
            </caption>
            <TableHeader>
                <TableRow>
                    <TableHead>
                        {t('purchase_order_payment.panel.columns.date')}
                    </TableHead>
                    <TableHead className="text-right">
                        {t('purchase_order_payment.panel.columns.amount')}
                    </TableHead>
                    <TableHead>
                        {t('purchase_order_payment.panel.columns.note')}
                    </TableHead>
                    <TableHead>
                        {t('purchase_order_payment.panel.columns.recorded')}
                    </TableHead>
                    <TableHead>
                        {t('purchase_order_payment.panel.columns.action')}
                    </TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {entries.map((entry) => (
                    <TableRow key={entry.id} data-entry-id={entry.id}>
                        <TableCell className="align-top">
                            <p className="text-foreground text-sm">
                                {entry.paid_on === null
                                    ? empty
                                    : formatCalendarDate(entry.paid_on)}
                            </p>
                            <Marker entry={entry} />
                        </TableCell>
                        <TableCell className="text-right align-top whitespace-nowrap">
                            {entry.amount === null
                                ? empty
                                : formatRupiahExact(entry.amount)}
                        </TableCell>
                        <TableCell className="align-top">
                            <Lines entry={entry} entries={entries} />
                        </TableCell>
                        <TableCell className="text-foreground/70 align-top text-xs">
                            {recorded(entry, t)}
                        </TableCell>
                        <TableCell className="align-top">
                            <EntryActions entry={entry} onVoid={onVoid} />
                        </TableCell>
                    </TableRow>
                ))}
            </TableBody>
        </Table>
    );
}

function EntryCards({
    entries,
    onVoid,
    caption,
}: RowProps & { caption: string }) {
    const t = useTranslation();
    const empty = t('purchase_order_payment.panel.empty_value');

    return (
        <ul aria-label={caption} className="grid gap-3">
            {entries.map((entry) => (
                <li
                    key={entry.id}
                    data-entry-id={entry.id}
                    className="border-divider grid gap-1.5 border-b pb-3"
                >
                    <div className="flex flex-wrap items-baseline justify-between gap-x-3">
                        <p className="text-foreground text-sm font-bold">
                            {entry.paid_on === null
                                ? empty
                                : formatCalendarDate(entry.paid_on)}
                        </p>
                        <p className="text-foreground text-sm font-bold">
                            {entry.amount === null
                                ? empty
                                : formatRupiahExact(entry.amount)}
                        </p>
                    </div>
                    <Marker entry={entry} />
                    <Lines entry={entry} entries={entries} />
                    <p className="text-foreground/70 text-xs">
                        {recorded(entry, t)}
                    </p>
                    <EntryActions entry={entry} onVoid={onVoid} />
                </li>
            ))}
        </ul>
    );
}
