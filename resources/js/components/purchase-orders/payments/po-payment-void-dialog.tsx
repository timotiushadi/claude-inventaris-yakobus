import { useForm } from '@inertiajs/react';
import { useId, useRef, useState } from 'react';
import type { FormEvent, RefObject } from 'react';
import PurchaseOrderPaymentController from '@/actions/App/Http/Controllers/PurchaseOrders/PurchaseOrderPaymentController';
import {
    Field,
    fieldClass,
    FormErrorBox,
    formLevelErrors,
    invalidClass,
} from '@/components/assets/child-items/form-parts';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { formatCalendarDate, formatRupiahExact } from '@/lib/format';
import { useTranslation } from '@/lib/translations';
import { cn } from '@/lib/utils';

/** Target yang DIBEKUKAN saat dialog dibuka (tidak dibaca dari prop sesudahnya). */
export type VoidTarget = {
    orderId: string;
    paymentId: string;
    /** 'YYYY-MM-DD' dan string desimal dari server; hanya untuk ringkasan. */
    paidOn: string | null;
    amount: string | null;
    expectedEntryCount: number;
    /** Batas alasan dari server (`limits.note_max`); klien tidak memegang angka sendiri. */
    reasonMax: number;
};

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    target: VoidTarget;
    /** Pemicu yang menerima fokus saat dialog ditutup bila masih ada di DOM. */
    restoreFocusTo: RefObject<HTMLElement | null>;
    /** Cadangan fokus (judul panel) bila pemicu sudah hilang karena baris menjadi final. */
    fallbackFocusTo: RefObject<HTMLElement | null>;
};

const FIELD_KEYS = ['reason'];

/**
 * Dialog Batalkan Pembayaran PO (SCR-G13, checkpoint 6.11d; `POST purchase-orders/{id}/payments/{payment}/void`). Alasan wajib
 * (maks 1000); ringkasan tanggal dan nominal dibekukan bersama id dan hitungan baris. Badan persis {reason, expected_entry_count}.
 * Konflik tampak sukses bagi `useForm` (302 + toast), jadi dialog menutup HANYA bila `payments.expected_entry_count` di props
 * berubah sesudah `onSuccess` (pola G-290 T2); galat isian menahan dialog dengan alasan utuh. Baris asal TIDAK diubah di klien:
 * server menambah baris pembatalan (BR-20, S-04).
 */
export function PoPaymentVoidDialog({
    open,
    onOpenChange,
    target,
    restoreFocusTo,
    fallbackFocusTo,
}: Props) {
    const [processing, setProcessing] = useState(false);

    const handleOpenChange = (next: boolean) => {
        if (!processing) {
            onOpenChange(next);
        }
    };

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogContent
                onCloseAutoFocus={(event) => {
                    const trigger = restoreFocusTo.current;
                    const element = trigger?.isConnected
                        ? trigger
                        : fallbackFocusTo.current;

                    if (element) {
                        event.preventDefault();
                        element.focus();
                    }
                }}
                className={cn(
                    'bg-ground gap-5 p-6 sm:max-w-[560px]',
                    processing && '[&>button]:hidden',
                )}
            >
                <VoidForm
                    target={target}
                    processing={processing}
                    setProcessing={setProcessing}
                    onClose={() => onOpenChange(false)}
                />
            </DialogContent>
        </Dialog>
    );
}

function VoidForm({
    target,
    processing,
    setProcessing,
    onClose,
}: {
    target: VoidTarget;
    processing: boolean;
    setProcessing: (processing: boolean) => void;
    onClose: () => void;
}) {
    const t = useTranslation();
    const uid = useId();
    const submitting = useRef(false);
    // Dibekukan saat dialog dibuka.
    const [seen] = useState(target);
    const form = useForm({ reason: '' });
    const { data, setData, errors } = form;
    const busy = processing || form.processing;
    const empty = data.reason.trim() === '';
    const id = (name: string) => `${uid}-${name}`;

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (busy || submitting.current || empty) {
            return;
        }

        submitting.current = true;

        form.transform((current) => ({
            reason: current.reason,
            expected_entry_count: seen.expectedEntryCount,
        }));

        form.post(
            PurchaseOrderPaymentController.voidMethod({
                purchaseOrder: seen.orderId,
                payment: seen.paymentId,
            }).url,
            {
                preserveScroll: true,
                // Konflik = 302 + toast pada komponen yang sama: state dipertahankan supaya alasan tidak hilang.
                preserveState: true,
                onStart: () => setProcessing(true),
                onSuccess: (page) => {
                    const count = (
                        page.props as {
                            payments?: { expected_entry_count?: number } | null;
                        }
                    ).payments?.expected_entry_count;

                    // Tutup hanya bila hitungan baris berubah; hitungan sama = konflik lain, dialog tetap terbuka.
                    if (
                        count !== undefined &&
                        count !== seen.expectedEntryCount
                    ) {
                        onClose();
                    }
                },
                onFinish: () => {
                    submitting.current = false;
                    setProcessing(false);
                },
            },
        );
    };

    const summary: [string, string][] = [
        [
            t('purchase_order_payment.void_dialog.summary_date'),
            formatCalendarDate(seen.paidOn),
        ],
        [
            t('purchase_order_payment.void_dialog.summary_amount'),
            formatRupiahExact(seen.amount),
        ],
    ];

    return (
        <>
            <DialogHeader>
                <DialogTitle className="text-[15px] font-bold">
                    {t('purchase_order_payment.void_dialog.title')}
                </DialogTitle>
                <DialogDescription className="text-foreground text-[13px]">
                    {t('purchase_order_payment.void_dialog.description')}
                </DialogDescription>
            </DialogHeader>

            <form onSubmit={submit} noValidate className="flex flex-col gap-5">
                <FormErrorBox
                    title={t('purchase_order_payment.void_dialog.error_title')}
                    messages={formLevelErrors(errors, FIELD_KEYS)}
                />

                <dl className="bg-surface text-foreground grid gap-1.5 px-3 py-2.5 text-[13px]">
                    {summary.map(([label, value]) => (
                        <div key={label} className="flex flex-wrap gap-x-2">
                            <dt className="text-foreground/70">{label}:</dt>
                            <dd className="font-bold break-all">{value}</dd>
                        </div>
                    ))}
                </dl>

                <Field>
                    <Label htmlFor={id('reason')}>
                        {t('purchase_order_payment.void_dialog.reason_label')}
                    </Label>
                    <textarea
                        id={id('reason')}
                        value={data.reason}
                        maxLength={seen.reasonMax}
                        rows={3}
                        onChange={(event) =>
                            setData('reason', event.target.value)
                        }
                        required
                        aria-invalid={errors.reason ? true : undefined}
                        aria-describedby={
                            [
                                errors.reason ? id('reason-error') : null,
                                id('reason-hint'),
                            ]
                                .filter(Boolean)
                                .join(' ') || undefined
                        }
                        className={cn(
                            fieldClass,
                            'min-h-20',
                            errors.reason && invalidClass,
                        )}
                    />
                    <div className="text-foreground/70 flex justify-between gap-2 text-xs">
                        <p id={id('reason-hint')}>
                            {t(
                                'purchase_order_payment.void_dialog.reason_hint',
                                {
                                    max: seen.reasonMax,
                                },
                            )}
                        </p>
                        <p>
                            {t('purchase_order_payment.void_dialog.counter', {
                                count: data.reason.length,
                                max: seen.reasonMax,
                            })}
                        </p>
                    </div>
                    <InputError
                        id={id('reason-error')}
                        className="text-xs"
                        message={errors.reason}
                    />
                </Field>

                <DialogFooter className="flex-row justify-end gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        disabled={busy}
                        onClick={onClose}
                        className="min-h-11 flex-1 disabled:opacity-45 sm:flex-none"
                    >
                        {t('purchase_order_payment.void_dialog.back')}
                    </Button>
                    <Button
                        type="submit"
                        variant="destructive"
                        disabled={busy || empty}
                        className="min-h-11 flex-1 disabled:opacity-45 sm:flex-none"
                    >
                        {busy
                            ? t('purchase_order_payment.void_dialog.saving')
                            : t('purchase_order_payment.void_dialog.confirm')}
                    </Button>
                </DialogFooter>
            </form>
        </>
    );
}
