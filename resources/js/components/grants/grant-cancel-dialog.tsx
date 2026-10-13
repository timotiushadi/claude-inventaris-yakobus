import { useForm } from '@inertiajs/react';
import { useId, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import GrantController from '@/actions/App/Http/Controllers/Movements/GrantController';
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

type Props = {
    transferId: string;
    transferNumber: string;
};

const FIELD_KEYS = ['cancel_reason'];

/**
 * Pemicu dan dialog Batalkan Hibah (SCR-F12, G-171 butir 4). Pemanggil hanya merendernya bagi
 * pemegang kapabilitas batal dan selama Diajukan. Alasan wajib (maks 1000). Id dan nomor catatan
 * DIBEKUKAN saat dialog dibuka; isi dialog hanya ada saat terbuka, jadi isian mulai bersih.
 * Dialog tidak bisa ditutup di tengah pengiriman. Penolakan server (sudah ditutup/dibatalkan)
 * muncul di kotak galat form; konflik datang sebagai toast.
 */
export function GrantCancelDialog({ transferId, transferNumber }: Props) {
    const t = useTranslation();
    const [open, setOpen] = useState(false);
    const [processing, setProcessing] = useState(false);
    // Dibekukan saat tombol ditekan; prop yang berganti sesudahnya tidak dibaca.
    const [frozen, setFrozen] = useState({ transferId, transferNumber });

    return (
        <>
            <Button
                type="button"
                variant="outline"
                onClick={() => {
                    setFrozen({ transferId, transferNumber });
                    setOpen(true);
                }}
                className="min-h-11"
            >
                {t('grant_document.cancel.trigger')}
            </Button>
            <Dialog
                open={open}
                onOpenChange={(next) => {
                    if (!processing) {
                        setOpen(next);
                    }
                }}
            >
                <DialogContent
                    className={cn(
                        'bg-ground max-h-[90vh] max-w-full gap-5 overflow-y-auto p-6 sm:max-w-[560px]',
                        processing && '[&>button]:hidden',
                    )}
                >
                    <DialogHeader>
                        <DialogTitle className="text-[15px] font-bold">
                            {t('grant_document.cancel.title', {
                                number: frozen.transferNumber,
                            })}
                        </DialogTitle>
                        <DialogDescription className="text-foreground text-[13px]">
                            {t('grant_document.cancel.body')}
                        </DialogDescription>
                    </DialogHeader>
                    <CancelForm
                        transferId={frozen.transferId}
                        processing={processing}
                        setProcessing={setProcessing}
                        onClose={() => setOpen(false)}
                    />
                </DialogContent>
            </Dialog>
        </>
    );
}

function CancelForm({
    transferId,
    processing,
    setProcessing,
    onClose,
}: {
    transferId: string;
    processing: boolean;
    setProcessing: (processing: boolean) => void;
    onClose: () => void;
}) {
    const t = useTranslation();
    const uid = useId();
    const submitting = useRef(false);
    // Dibekukan saat dialog dibuka.
    const [frozenId] = useState(transferId);
    const form = useForm({ cancel_reason: '' });
    const { data, setData, errors } = form;
    const busy = processing || form.processing;
    const id = (name: string) => `${uid}-${name}`;

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (busy || submitting.current || data.cancel_reason.trim() === '') {
            return;
        }

        submitting.current = true;

        form.post(GrantController.cancel(frozenId).url, {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onSuccess: onClose,
            onFinish: () => {
                submitting.current = false;
                setProcessing(false);
            },
        });
    };

    return (
        <form onSubmit={submit} noValidate className="flex flex-col gap-5">
            <FormErrorBox
                title={t('grant_document.cancel.error_title')}
                messages={formLevelErrors(errors, FIELD_KEYS)}
            />

            <Field>
                <Label htmlFor={id('cancel_reason')}>
                    {t('grant_document.cancel.reason')}
                </Label>
                <textarea
                    id={id('cancel_reason')}
                    value={data.cancel_reason}
                    maxLength={1000}
                    rows={3}
                    onChange={(event) =>
                        setData('cancel_reason', event.target.value)
                    }
                    required
                    aria-invalid={errors.cancel_reason ? true : undefined}
                    aria-describedby={
                        [
                            errors.cancel_reason
                                ? id('cancel_reason-error')
                                : null,
                            id('cancel_reason-hint'),
                        ]
                            .filter(Boolean)
                            .join(' ') || undefined
                    }
                    className={cn(
                        fieldClass,
                        'min-h-20',
                        errors.cancel_reason && invalidClass,
                    )}
                />
                <p
                    id={id('cancel_reason-hint')}
                    className="text-foreground/70 text-xs"
                >
                    {t('grant_document.cancel.reason_hint')}
                </p>
                <InputError
                    id={id('cancel_reason-error')}
                    className="text-xs"
                    message={errors.cancel_reason}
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
                    {t('grant_document.cancel.close')}
                </Button>
                <Button
                    type="submit"
                    disabled={busy || data.cancel_reason.trim() === ''}
                    className="min-h-11 flex-1 disabled:opacity-45 sm:flex-none"
                >
                    {busy
                        ? t('grant_document.cancel.saving')
                        : t('grant_document.cancel.confirm')}
                </Button>
            </DialogFooter>
        </form>
    );
}
