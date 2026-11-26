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
import { useTranslation } from '@/lib/translations';
import { cn } from '@/lib/utils';

/** Batas nama M&E (`PurchaseOrderException::ME_NAME_MAX`); server menegakkan, klien hanya petunjuk. */
const ME_NAME_MAX = 100;

const FIELD_KEYS = ['me_name'];

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    order: { id: string; po_number: string; revision: number };
    restoreFocusTo?: RefObject<HTMLElement | null>;
};

/**
 * Dialog Terbitkan Draft Konfirmasi (checkpoint 6.11b, Q-G2; `POST purchase-orders/{id}/confirmation`). Nama petugas M&E
 * wajib (maks 100) dan diketik; badan persis {me_name, expected_revision}. Penerbitan BUKAN transisi: status dan revisi TIDAK
 * berubah, jadi dialog menutup HANYA bila `confirmation.issued_at` di props menjadi terisi (G-290 T2); konflik (302 + toast)
 * membiarkannya terbuka dengan isian utuh. Id dan revisi dibekukan saat dibuka.
 */
export function PoConfirmationIssueDialog({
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
                <IssueForm
                    order={order}
                    processing={processing}
                    setProcessing={setProcessing}
                    onClose={() => onOpenChange(false)}
                />
            </DialogContent>
        </Dialog>
    );
}

function IssueForm({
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
    const [seen] = useState(order);
    const form = useForm({ me_name: '' });
    const { data, setData, errors } = form;
    const busy = processing || form.processing;
    const empty = data.me_name.trim() === '';
    const id = (name: string) => `${uid}-${name}`;

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (busy || submitting.current || empty) {
            return;
        }

        submitting.current = true;

        form.transform((current) => ({
            me_name: current.me_name,
            expected_revision: seen.revision,
        }));

        form.post(PurchaseOrderController.issueConfirmation(seen.id).url, {
            preserveScroll: true,
            preserveState: true,
            onStart: () => setProcessing(true),
            onSuccess: (page) => {
                const issuedAt = (
                    page.props as {
                        confirmation?: { issued_at?: string | null } | null;
                    }
                ).confirmation?.issued_at;

                // Tutup hanya bila Draft Konfirmasi tercatat terbit; selainnya = konflik, dialog tetap terbuka.
                if (issuedAt !== undefined && issuedAt !== null) {
                    onClose();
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
                <DialogTitle className="text-[15px] font-bold">
                    {t('purchase_order.confirmation.issue.title', {
                        number: seen.po_number,
                    })}
                </DialogTitle>
                <DialogDescription className="text-foreground text-[13px]">
                    {t('purchase_order.confirmation.issue.description')}
                </DialogDescription>
            </DialogHeader>

            <form onSubmit={submit} noValidate className="flex flex-col gap-5">
                <FormErrorBox
                    title={t('purchase_order.confirmation.issue.error_title')}
                    messages={formLevelErrors(errors, FIELD_KEYS)}
                />

                <Field>
                    <Label htmlFor={id('me_name')}>
                        {t('purchase_order.confirmation.issue.me_label')}
                    </Label>
                    <input
                        id={id('me_name')}
                        type="text"
                        value={data.me_name}
                        maxLength={ME_NAME_MAX}
                        disabled={busy}
                        onChange={(event) =>
                            setData('me_name', event.target.value)
                        }
                        required
                        aria-invalid={errors.me_name ? true : undefined}
                        aria-describedby={
                            [
                                errors.me_name ? id('me_name-error') : null,
                                id('me_name-hint'),
                            ]
                                .filter(Boolean)
                                .join(' ') || undefined
                        }
                        className={cn(
                            fieldClass,
                            errors.me_name && invalidClass,
                        )}
                    />
                    <p
                        id={id('me_name-hint')}
                        className="text-foreground/70 text-xs"
                    >
                        {t('purchase_order.confirmation.issue.me_hint')}
                    </p>
                    <InputError
                        id={id('me_name-error')}
                        className="text-xs"
                        message={errors.me_name}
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
                        {t('purchase_order.confirmation.issue.close')}
                    </Button>
                    <Button
                        type="submit"
                        disabled={busy || empty}
                        className="min-h-11 flex-1 disabled:opacity-45 sm:flex-none"
                    >
                        {busy
                            ? t('purchase_order.confirmation.issue.submitting')
                            : t('purchase_order.confirmation.issue.submit')}
                    </Button>
                </DialogFooter>
            </form>
        </>
    );
}
