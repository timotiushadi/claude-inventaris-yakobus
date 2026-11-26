import { useForm } from '@inertiajs/react';
import { useId, useRef, useState } from 'react';
import type { FormEvent, RefObject } from 'react';
import PurchaseOrderController from '@/actions/App/Http/Controllers/PurchaseOrders/PurchaseOrderController';
import {
    Field,
    fieldClass,
    FormErrorBox,
    formLevelErrors,
    invalidClass,
} from '@/components/assets/child-items/form-parts';
import InputError from '@/components/input-error';
import { hasMoneyAmount } from '@/components/purchase-orders/payments/money-text';
import type { OpenWorkSession } from '@/components/purchase-orders/types';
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
import { formatRupiahExact } from '@/lib/format';
import { useTranslation } from '@/lib/translations';
import { cn } from '@/lib/utils';

/** Batas alasan batal (`PurchaseOrderException::CANCEL_REASON_MAX`); server menegakkan, klien hanya petunjuk. */
const REASON_MAX = 1000;

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    order: {
        id: string;
        po_number: string;
        revision: number;
        status: string;
        mitra: string;
        /** Jumlah baris aset PO (`items.length`). */
        asset_count: number;
        /** Sesi kerja vendor yang berjalan (6.7c, G-293 (e)); null bila tidak ada. Dibekukan bersama ringkasan. */
        open_work_session: OpenWorkSession | null;
        /**
         * Usulan status vendor yang menunggu dan akan ditolak otomatis bila PO dibatalkan (6.9c, DA-6.9c-9): angka dari
         * server, dibekukan bersama ringkasan; null bila bukan pemegang tab usulan atau pembatal.
         */
        pending_proposal_count: number | null;
        /**
         * Jumlah terbayar (string desimal dari server, 6.11d, Q-H3 = A): hanya bagi pemegang `viewPayments`, selain itu null/tanpa nilai.
         * Dibekukan bersama ringkasan. Pemberitahuan tampil bila ada nilai bukan nol; pembatalan PO tidak ditolak karenanya.
         */
        paid_total?: string | null;
    };
    /** Pemicu yang menerima fokus saat dialog ditutup (Radix hanya mengembalikan fokus ke `DialogTrigger`). */
    restoreFocusTo?: RefObject<HTMLElement | null>;
};

const FIELD_KEYS = ['reason'];

/**
 * Dialog Batalkan PO (SCR-G15, checkpoint 6.6b, Q5). Dirender hanya bagi pemegang `po.cancel` pada PO yang masih
 * dapat dibatalkan (Draft, Terbit, Dalam Pengerjaan). Ringkasan (nomor, Mitra, status, jumlah aset, sesi kerja
 * berjalan: "SPK ..." dari `open_work_session` server plus catatan bahwa sesi ikut ditutup, atau "—" bila tidak ada;
 * 6.7c, G-293 (e)) mendahului alasan wajib (maks 1000; penghitung dan
 * `maxLength`). Id, revisi, dan status DIBEKUKAN saat dialog dibuka; kirim persis {reason, expected_revision}.
 * Konflik Inertia tampak sukses bagi `useForm` (302 + toast), jadi dialog menutup HANYA bila status di props berubah
 * (T2); selain itu tetap terbuka dengan alasan utuh. Tidak bisa ditutup di tengah pengiriman.
 */
export function PoCancelDialog({
    open,
    onOpenChange,
    order,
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
                    'bg-ground gap-5 p-6 sm:max-w-[560px]',
                    processing && '[&>button]:hidden',
                )}
            >
                {/* Isi hanya ada saat terbuka: isian mulai bersih dan data beku di setiap pembukaan. */}
                <CancelForm
                    order={order}
                    processing={processing}
                    setProcessing={setProcessing}
                    onClose={() => onOpenChange(false)}
                />
            </DialogContent>
        </Dialog>
    );
}

function CancelForm({
    order,
    processing,
    setProcessing,
    onClose,
}: {
    order: Props['order'];
    processing: boolean;
    setProcessing: (processing: boolean) => void;
    onClose: () => void;
}) {
    const t = useTranslation();
    const uid = useId();
    const submitting = useRef(false);
    // Dibekukan saat dialog dibuka.
    const [seen] = useState(order);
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
            expected_revision: seen.revision,
        }));

        form.post(PurchaseOrderController.cancel(seen.id).url, {
            preserveScroll: true,
            // Konflik = 302 + toast pada komponen yang sama: state dipertahankan supaya alasan tidak hilang.
            preserveState: true,
            onStart: () => setProcessing(true),
            onSuccess: (page) => {
                const status = (
                    page.props as { purchase_order?: { status?: string } }
                ).purchase_order?.status;

                // Tutup hanya bila status berubah (Dibatalkan); status sama = konflik, dialog tetap terbuka.
                if (status !== undefined && status !== seen.status) {
                    onClose();
                }
            },
            onFinish: () => {
                submitting.current = false;
                setProcessing(false);
            },
        });
    };

    const summary: [string, string][] = [
        [t('purchase_order.cancel.summary.number'), seen.po_number],
        [t('purchase_order.cancel.summary.mitra'), seen.mitra],
        [
            t('purchase_order.cancel.summary.status'),
            t(`purchase_order.status.${seen.status}`),
        ],
        [t('purchase_order.cancel.summary.assets'), String(seen.asset_count)],
        [
            t('purchase_order.cancel.summary.sessions'),
            seen.open_work_session === null
                ? t('purchase_order.cancel.sessions_none')
                : t('purchase_order.cancel.sessions_running', {
                      spk: seen.open_work_session.spk_number,
                  }),
        ],
    ];

    return (
        <>
            <DialogHeader>
                <DialogTitle className="text-[15px] font-bold">
                    {t('purchase_order.cancel.title', {
                        number: seen.po_number,
                    })}
                </DialogTitle>
                <DialogDescription className="text-foreground text-[13px]">
                    {t(
                        seen.status === 'draft'
                            ? 'purchase_order.cancel.warning_draft'
                            : 'purchase_order.cancel.warning',
                    )}
                </DialogDescription>
            </DialogHeader>

            <form onSubmit={submit} noValidate className="flex flex-col gap-5">
                <FormErrorBox
                    title={t('purchase_order.cancel.error_title')}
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

                {seen.open_work_session !== null && (
                    <p
                        role="note"
                        className="bg-surface text-foreground px-3 py-2.5 text-[13px]"
                    >
                        {t('purchase_order.cancel.sessions_close_note')}
                    </p>
                )}

                {seen.pending_proposal_count !== null &&
                    seen.pending_proposal_count > 0 && (
                        <p
                            role="note"
                            className="bg-surface text-foreground px-3 py-2.5 text-[13px]"
                        >
                            {t('purchase_order.cancel.proposals_note', {
                                count: seen.pending_proposal_count,
                            })}
                        </p>
                    )}

                {hasMoneyAmount(seen.paid_total) && (
                    <p
                        role="note"
                        className="bg-surface text-foreground px-3 py-2.5 text-[13px]"
                    >
                        {t('purchase_order.cancel.paid_note', {
                            paid: formatRupiahExact(seen.paid_total),
                        })}
                    </p>
                )}

                <Field>
                    <Label htmlFor={id('reason')}>
                        {t('purchase_order.cancel.reason_label')}
                    </Label>
                    <textarea
                        id={id('reason')}
                        value={data.reason}
                        maxLength={REASON_MAX}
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
                            {t('purchase_order.cancel.reason_hint')}
                        </p>
                        <p>
                            {t('purchase_order.cancel.counter', {
                                count: data.reason.length,
                                max: REASON_MAX,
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
                        {t('purchase_order.cancel.back')}
                    </Button>
                    <Button
                        type="submit"
                        variant="destructive"
                        disabled={busy || empty}
                        className="min-h-11 flex-1 disabled:opacity-45 sm:flex-none"
                    >
                        {busy
                            ? t('purchase_order.cancel.saving')
                            : t('purchase_order.cancel.confirm')}
                    </Button>
                </DialogFooter>
            </form>
        </>
    );
}
