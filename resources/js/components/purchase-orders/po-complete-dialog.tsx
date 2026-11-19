import { useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { FormEvent, RefObject } from 'react';
import PurchaseOrderController from '@/actions/App/Http/Controllers/PurchaseOrders/PurchaseOrderController';
import {
    FormErrorBox,
    formLevelErrors,
} from '@/components/assets/child-items/form-parts';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useTranslation } from '@/lib/translations';
import { cn } from '@/lib/utils';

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
    };
    /** Pemicu yang menerima fokus saat dialog ditutup (Radix hanya mengembalikan fokus ke `DialogTrigger`). */
    restoreFocusTo?: RefObject<HTMLElement | null>;
};

/**
 * Dialog Nyatakan Selesai (tombol cadangan Q-G1, checkpoint 6.11b; `POST purchase-orders/{id}/completion`). Hanya dirender
 * bagi `can.complete` (Policy + status Dalam Pengerjaan). Id, revisi, dan status DIBEKUKAN saat dialog dibuka; badan persis
 * {expected_revision}. Penolakan bisnis (crosscheck belum lolos, sesi terbuka) datang pada kunci galat `completion`; konflik
 * (revisi basi, status berubah) tampak sukses bagi `useForm` (302 + toast), jadi dialog menutup HANYA bila
 * `purchase_order.status` di props berubah (G-290 T2). Tidak bisa ditutup di tengah pengiriman.
 */
export function PoCompleteDialog({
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
                    'bg-ground gap-5 p-6 sm:max-w-[520px]',
                    processing && '[&>button]:hidden',
                )}
            >
                {/* Isi hanya ada saat terbuka: id/revisi/status beku di setiap pembukaan. */}
                <CompleteForm
                    order={order}
                    processing={processing}
                    setProcessing={setProcessing}
                    onClose={() => onOpenChange(false)}
                />
            </DialogContent>
        </Dialog>
    );
}

function CompleteForm({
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
    const submitting = useRef(false);
    const [seen] = useState(order);
    const form = useForm({});
    const busy = processing || form.processing;

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (busy || submitting.current) {
            return;
        }

        submitting.current = true;

        form.transform(() => ({ expected_revision: seen.revision }));

        form.post(PurchaseOrderController.complete(seen.id).url, {
            preserveScroll: true,
            preserveState: true,
            onStart: () => setProcessing(true),
            onSuccess: (page) => {
                const status = (
                    page.props as { purchase_order?: { status?: string } }
                ).purchase_order?.status;

                // Tutup hanya bila status berubah (Selesai); status sama = konflik, dialog tetap terbuka.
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
        [t('purchase_order.complete.summary.number'), seen.po_number],
        [t('purchase_order.complete.summary.mitra'), seen.mitra],
        [t('purchase_order.complete.summary.assets'), String(seen.asset_count)],
    ];

    return (
        <>
            <DialogHeader>
                <DialogTitle className="text-[15px] font-bold">
                    {t('purchase_order.complete.title', {
                        number: seen.po_number,
                    })}
                </DialogTitle>
                <DialogDescription className="text-foreground text-[13px]">
                    {t('purchase_order.complete.description')}
                </DialogDescription>
            </DialogHeader>

            <form onSubmit={submit} noValidate className="flex flex-col gap-5">
                <FormErrorBox
                    title={t('purchase_order.complete.error_title')}
                    messages={formLevelErrors(form.errors, [])}
                />

                <dl className="bg-surface text-foreground grid gap-1.5 px-3 py-2.5 text-[13px]">
                    {summary.map(([label, value]) => (
                        <div key={label} className="flex flex-wrap gap-x-2">
                            <dt className="text-foreground/70">{label}:</dt>
                            <dd className="font-bold break-all">{value}</dd>
                        </div>
                    ))}
                </dl>

                <p
                    role="note"
                    className="bg-surface text-foreground px-3 py-2.5 text-[13px]"
                >
                    {t('purchase_order.complete.warning')}
                </p>

                <DialogFooter className="flex-row justify-end gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        disabled={busy}
                        onClick={onClose}
                        className="min-h-11 flex-1 disabled:opacity-45 sm:flex-none"
                    >
                        {t('purchase_order.complete.back')}
                    </Button>
                    <Button
                        type="submit"
                        disabled={busy}
                        className="min-h-11 flex-1 disabled:opacity-45 sm:flex-none"
                    >
                        {busy
                            ? t('purchase_order.complete.saving')
                            : t('purchase_order.complete.confirm')}
                    </Button>
                </DialogFooter>
            </form>
        </>
    );
}
