import { useForm } from '@inertiajs/react';
import { FileText } from 'lucide-react';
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
import { MoneyInput } from '@/components/money-input';
import type { PoPaymentLimits } from '@/components/purchase-orders/types';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { formatFileSize, formatRupiahExact, todayInWib } from '@/lib/format';
import { useTranslation } from '@/lib/translations';
import { cn } from '@/lib/utils';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    order: { id: string; po_number: string };
    /** Hitungan baris, sisa tagihan, dan batas dari server; DIBEKUKAN saat dialog dibuka (jangan dibaca dari prop sesudahnya). */
    payments: {
        expected_entry_count: number;
        remaining: string;
        limits: PoPaymentLimits;
    };
    /** Pemicu yang menerima fokus saat dialog ditutup (Radix hanya mengembalikan fokus ke `DialogTrigger`). */
    restoreFocusTo?: RefObject<HTMLElement | null>;
};

/** Kunci galat yang punya tempatnya sendiri; sisanya (mis. `expected_entry_count`) masuk kotak galat form. */
const FIELD_KEYS = ['amount', 'paid_on', 'note', 'invoice'];

/**
 * Dialog Catat Pembayaran PO (SCR-G13, checkpoint 6.11d; `POST purchase-orders/{id}/payments`, multipart). Nominal = teks mentah
 * (`MoneyInput` menyimpan string tanpa titik ribuan; klien TIDAK mengubahnya ke angka dan TIDAK menghitung sisa); semua aturan
 * ditegakkan server. Badan persis {amount, paid_on, note, invoice?, expected_entry_count}; id PO dan hitungan baris DIBEKUKAN saat
 * dibuka. Konflik tampak sukses bagi `useForm` (302 + toast), jadi dialog menutup HANYA bila `payments.expected_entry_count` di props
 * berubah sesudah `onSuccess` (pola G-290 T2: pembayaran tercatat, atau data memang sudah berubah dan harus ditinjau); galat isian
 * (mis. lebih bayar = `errors.amount`) menahan dialog dengan isian utuh. 413 lewat `onHttpException`; ukuran tidak dicek di klien.
 */
export function PoPaymentRecordDialog({
    open,
    onOpenChange,
    order,
    payments,
    restoreFocusTo,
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
                    if (restoreFocusTo?.current) {
                        event.preventDefault();
                        restoreFocusTo.current.focus();
                    }
                }}
                className={cn(
                    'bg-ground gap-5 p-6 sm:max-w-[600px]',
                    processing && '[&>button]:hidden',
                )}
            >
                {/* Isi hanya ada saat terbuka: isian mulai bersih dan data beku di setiap pembukaan. */}
                <RecordForm
                    order={order}
                    payments={payments}
                    processing={processing}
                    setProcessing={setProcessing}
                    onClose={() => onOpenChange(false)}
                />
            </DialogContent>
        </Dialog>
    );
}

function RecordForm({
    order,
    payments,
    processing,
    setProcessing,
    onClose,
}: {
    order: Props['order'];
    payments: Props['payments'];
    processing: boolean;
    setProcessing: (processing: boolean) => void;
    onClose: () => void;
}) {
    const t = useTranslation();
    const uid = useId();
    const submitting = useRef(false);
    // Dibekukan saat dialog dibuka.
    const [seen] = useState({ orderId: order.id, ...payments });
    const [tooLarge, setTooLarge] = useState(false);

    const form = useForm<{
        amount: string;
        paid_on: string;
        note: string;
        invoice: File | null;
    }>({
        amount: '',
        paid_on: todayInWib(),
        note: '',
        invoice: null,
    });
    const { data, setData, errors } = form;
    const busy = processing || form.processing;
    const incomplete = data.amount === '' || data.paid_on === '';
    const id = (name: string) => `${uid}-${name}`;
    const maxSize = formatFileSize(seen.limits.invoice_max_kb * 1024);
    const types = seen.limits.invoice_extensions
        .map((extension) => extension.toUpperCase())
        .join(', ');
    const percent = form.progress?.percentage ?? 0;
    const file = data.invoice;
    const invoiceError =
        errors.invoice ??
        (tooLarge
            ? t('purchase_order_payment.record_dialog.invoice_too_large', {
                  max: maxSize,
              })
            : '');

    const describedBy = (name: string, error?: string, extra?: string) =>
        [error ? id(`${name}-error`) : null, extra ?? null]
            .filter((value): value is string => value !== null)
            .join(' ') || undefined;

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (busy || submitting.current || incomplete) {
            return;
        }

        submitting.current = true;
        setTooLarge(false);

        form.transform((current) => ({
            // Nominal tetap string mentah (tanpa Number/parseFloat): server menormalkan dan menolak yang tidak sah.
            amount: current.amount,
            paid_on: current.paid_on,
            note: current.note === '' ? null : current.note,
            ...(current.invoice === null ? {} : { invoice: current.invoice }),
            expected_entry_count: seen.expected_entry_count,
        }));

        form.post(PurchaseOrderPaymentController.store(seen.orderId).url, {
            forceFormData: true,
            preserveScroll: true,
            // Konflik = 302 + toast pada komponen yang sama: state dipertahankan supaya isian tidak hilang.
            preserveState: true,
            onStart: () => setProcessing(true),
            onSuccess: (page) => {
                const count = (
                    page.props as {
                        payments?: { expected_entry_count?: number } | null;
                    }
                ).payments?.expected_entry_count;

                // Tutup hanya bila hitungan baris berubah (pembayaran tercatat atau data berubah);
                // hitungan sama = konflik lain (mis. status PO), dialog tetap terbuka dengan isian utuh.
                if (
                    count !== undefined &&
                    count !== seen.expected_entry_count
                ) {
                    onClose();
                }
            },
            // 413 dilempar server web/PHP sebelum aplikasi (HTML bawaan); jangan biarkan Inertia membuka modal galat.
            onHttpException: (response) => {
                if (response.status === 413) {
                    setTooLarge(true);

                    return false;
                }
            },
            onFinish: () => {
                submitting.current = false;
                setProcessing(false);
            },
        });
    };

    return (
        <>
            <DialogHeader>
                <DialogTitle className="text-[15px] font-bold break-words">
                    {t('purchase_order_payment.record_dialog.title', {
                        number: order.po_number,
                    })}
                </DialogTitle>
                <DialogDescription className="text-foreground text-[13px]">
                    {t('purchase_order_payment.record_dialog.description')}
                </DialogDescription>
            </DialogHeader>

            <form onSubmit={submit} noValidate className="flex flex-col gap-5">
                <FormErrorBox
                    title={t(
                        'purchase_order_payment.record_dialog.error_title',
                    )}
                    messages={formLevelErrors(errors, FIELD_KEYS)}
                />

                <p
                    role="note"
                    className="bg-surface text-foreground px-3 py-2.5 text-[13px]"
                >
                    {t('purchase_order_payment.record_dialog.remaining_note', {
                        remaining: formatRupiahExact(seen.remaining),
                    })}
                </p>

                <Field>
                    <Label htmlFor={id('amount')}>
                        {t('purchase_order_payment.record_dialog.amount_label')}
                    </Label>
                    <MoneyInput
                        id={id('amount')}
                        value={data.amount}
                        onValueChange={(raw) => setData('amount', raw)}
                        disabled={busy}
                        required
                        aria-invalid={errors.amount ? true : undefined}
                        aria-describedby={describedBy(
                            'amount',
                            errors.amount,
                            id('amount-hint'),
                        )}
                        className={cn(
                            'min-h-11',
                            errors.amount && invalidClass,
                        )}
                    />
                    <p
                        id={id('amount-hint')}
                        className="text-foreground/70 text-xs"
                    >
                        {t('purchase_order_payment.record_dialog.amount_hint')}
                    </p>
                    <InputError
                        id={id('amount-error')}
                        className="text-xs"
                        message={errors.amount}
                    />
                </Field>

                <Field>
                    <Label htmlFor={id('paid_on')}>
                        {t(
                            'purchase_order_payment.record_dialog.paid_on_label',
                        )}
                    </Label>
                    <DateField
                        id={id('paid_on')}
                        min="2000-01-01"
                        max={todayInWib()}
                        value={data.paid_on}
                        onChange={(value) => setData('paid_on', value)}
                        disabled={busy}
                        required
                        aria-invalid={errors.paid_on ? true : undefined}
                        aria-describedby={describedBy(
                            'paid_on',
                            errors.paid_on,
                        )}
                        className={cn(
                            'min-h-11',
                            errors.paid_on && invalidClass,
                        )}
                    />
                    <InputError
                        id={id('paid_on-error')}
                        className="text-xs"
                        message={errors.paid_on}
                    />
                </Field>

                <Field>
                    <Label htmlFor={id('note')}>
                        {t('purchase_order_payment.record_dialog.note_label')}
                    </Label>
                    <textarea
                        id={id('note')}
                        value={data.note}
                        maxLength={seen.limits.note_max}
                        rows={2}
                        disabled={busy}
                        onChange={(event) =>
                            setData('note', event.target.value)
                        }
                        aria-invalid={errors.note ? true : undefined}
                        aria-describedby={describedBy(
                            'note',
                            errors.note,
                            id('note-hint'),
                        )}
                        className={cn(
                            fieldClass,
                            'min-h-16',
                            errors.note && invalidClass,
                        )}
                    />
                    <div className="text-foreground/70 flex justify-between gap-2 text-xs">
                        <p id={id('note-hint')}>
                            {t(
                                'purchase_order_payment.record_dialog.note_hint',
                                {
                                    max: seen.limits.note_max,
                                },
                            )}
                        </p>
                        <p>
                            {t('purchase_order_payment.record_dialog.counter', {
                                count: data.note.length,
                                max: seen.limits.note_max,
                            })}
                        </p>
                    </div>
                    <InputError
                        id={id('note-error')}
                        className="text-xs"
                        message={errors.note}
                    />
                </Field>

                <Field>
                    <Label htmlFor={id('invoice')}>
                        {t(
                            'purchase_order_payment.record_dialog.invoice_label',
                        )}
                    </Label>
                    <input
                        id={id('invoice')}
                        type="file"
                        accept={seen.limits.invoice_extensions
                            .map((extension) => `.${extension}`)
                            .join(',')}
                        disabled={busy}
                        onChange={(event) => {
                            setTooLarge(false);
                            setData('invoice', event.target.files?.[0] ?? null);
                        }}
                        aria-invalid={invoiceError ? true : undefined}
                        aria-describedby={describedBy(
                            'invoice',
                            invoiceError,
                            id('invoice-hint'),
                        )}
                        className={cn(fieldClass, invoiceError && invalidClass)}
                    />
                    <p
                        id={id('invoice-hint')}
                        className="text-foreground/70 text-xs"
                    >
                        {t(
                            'purchase_order_payment.record_dialog.invoice_hint',
                            {
                                types,
                                max: maxSize,
                            },
                        )}
                    </p>
                    <InputError
                        id={id('invoice-error')}
                        className="text-xs"
                        message={invoiceError}
                    />
                </Field>

                {file !== null && (
                    <section className="bg-surface text-foreground flex items-center gap-3 px-3 py-2.5 text-[13px]">
                        <FileText
                            aria-hidden="true"
                            className="size-8 shrink-0"
                        />
                        <span className="grid min-w-0 gap-0.5">
                            <span className="font-bold break-all">
                                {file.name}
                            </span>
                            <span className="text-foreground/70 text-xs">
                                {formatFileSize(file.size)}
                            </span>
                        </span>
                    </section>
                )}

                {busy && file !== null && (
                    <div
                        role="progressbar"
                        aria-label={t(
                            'purchase_order_payment.record_dialog.uploading',
                            { percent },
                        )}
                        aria-valuemin={0}
                        aria-valuemax={100}
                        aria-valuenow={percent}
                        className="grid gap-1"
                    >
                        <div className="bg-surface h-2 w-full">
                            <div
                                className="bg-primary h-full"
                                style={{ width: `${percent}%` }}
                            />
                        </div>
                        <span className="text-foreground text-xs">
                            {t(
                                'purchase_order_payment.record_dialog.uploading',
                                {
                                    percent,
                                },
                            )}
                        </span>
                    </div>
                )}

                <DialogFooter className="flex-row justify-end gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        disabled={busy}
                        onClick={onClose}
                        className="min-h-11 flex-1 disabled:opacity-45 sm:flex-none"
                    >
                        {t('purchase_order_payment.record_dialog.back')}
                    </Button>
                    <Button
                        type="submit"
                        disabled={busy || incomplete}
                        className="min-h-11 flex-1 disabled:opacity-45 sm:flex-none"
                    >
                        {busy
                            ? t('purchase_order_payment.record_dialog.saving')
                            : t('purchase_order_payment.record_dialog.submit')}
                    </Button>
                </DialogFooter>
            </form>
        </>
    );
}
