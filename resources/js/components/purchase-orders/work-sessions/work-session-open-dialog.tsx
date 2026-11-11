import { useEffect, useId, useState } from 'react';
import type { FormEvent, RefObject } from 'react';
import WorkSessionController from '@/actions/App/Http/Controllers/PurchaseOrders/WorkSessionController';
import {
    Field,
    fieldClass,
    FormErrorBox,
    invalidClass,
} from '@/components/assets/child-items/form-parts';
import InputError from '@/components/input-error';
import { useWorkSessionRequest } from '@/components/purchase-orders/work-sessions/use-work-session-request';
import {
    IssuedPhase,
    WorkSessionDialog,
} from '@/components/purchase-orders/work-sessions/work-session-dialog';
import type { IssuedLink } from '@/components/purchase-orders/work-sessions/work-session-dialog';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import {
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/lib/translations';
import { cn } from '@/lib/utils';

/** Batas nomor SPK (`OpenWorkSessionRequest`); server menegakkan, klien hanya petunjuk. */
const SPK_MAX = 100;

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    order: { id: string; po_number: string };
    /** Dipanggil setelah sukses atau konflik usang: pemanggil memuat ulang daftar sesi. */
    onChanged: () => void;
    restoreFocusTo?: RefObject<HTMLElement | null>;
};

type Issued = IssuedLink & {
    work_session: { id: string };
};

/**
 * Dialog Buka Sesi Kerja Vendor (SCR-G09, checkpoint 6.7c). Dua fase: isian (nomor SPK wajib, rencana tanggal kerja
 * opsional lewat `DateField`) lalu hasil (tautan dan token tampil SEKALI). Token hanya di state lokal inner `OpenForm`,
 * yang dilepas saat dialog tertutup. Id dan nomor PO dibekukan saat dialog dibuka.
 */
export function WorkSessionOpenDialog({
    open,
    onOpenChange,
    order,
    onChanged,
    restoreFocusTo,
}: Props) {
    const [locked, setLocked] = useState(false);

    const close = () => {
        setLocked(false);
        onOpenChange(false);
    };

    return (
        <WorkSessionDialog
            open={open}
            onOpenChange={onOpenChange}
            locked={locked}
            restoreFocusTo={restoreFocusTo}
        >
            <OpenForm
                order={order}
                setLocked={setLocked}
                onClose={close}
                onChanged={onChanged}
            />
        </WorkSessionDialog>
    );
}

function OpenForm({
    order,
    setLocked,
    onClose,
    onChanged,
}: {
    order: Props['order'];
    setLocked: (locked: boolean) => void;
    onClose: () => void;
    onChanged: () => void;
}) {
    const t = useTranslation();
    const uid = useId();
    const [seen] = useState(order);
    const [spk, setSpk] = useState('');
    const [date, setDate] = useState('');
    const [issued, setIssued] = useState<IssuedLink | null>(null);
    const request = useWorkSessionRequest<Issued>();
    const empty = spk.trim() === '';
    const id = (name: string) => `${uid}-${name}`;

    useEffect(() => {
        setLocked(request.processing || issued !== null);
    }, [request.processing, issued, setLocked]);

    if (issued !== null) {
        return (
            <IssuedPhase
                title={t('work_session.dialog.result_title_open')}
                issued={issued}
                onDone={onClose}
            />
        );
    }

    const submit = async (event: FormEvent) => {
        event.preventDefault();

        if (request.processing || empty) {
            return;
        }

        const result = await request.run(
            WorkSessionController.store(seen.id).url,
            { spk_number: spk, session_date: date === '' ? null : date },
        );

        if (result.ok) {
            setIssued({ link: result.data.link, token: result.data.token });
            onChanged();
        } else if (result.stale) {
            onChanged();
        }
    };

    const spkError = request.fieldErrors.spk_number;
    const dateError = request.fieldErrors.session_date;

    return (
        <>
            <DialogHeader>
                <DialogTitle className="text-[15px] font-bold">
                    {t('work_session.dialog.open_title')}
                </DialogTitle>
                <DialogDescription className="text-foreground text-[13px]">
                    {t('work_session.dialog.open_description', {
                        number: seen.po_number,
                    })}
                </DialogDescription>
            </DialogHeader>

            <form onSubmit={submit} noValidate className="flex flex-col gap-5">
                <FormErrorBox
                    title={t('work_session.dialog.open_error_title')}
                    messages={request.message === null ? [] : [request.message]}
                />

                <Field>
                    <Label htmlFor={id('spk')}>
                        {t('work_session.dialog.spk_label')}
                    </Label>
                    <input
                        id={id('spk')}
                        value={spk}
                        maxLength={SPK_MAX}
                        required
                        disabled={request.processing}
                        onChange={(event) => setSpk(event.target.value)}
                        aria-invalid={spkError ? true : undefined}
                        aria-describedby={
                            [spkError ? id('spk-error') : null, id('spk-hint')]
                                .filter(Boolean)
                                .join(' ') || undefined
                        }
                        className={cn(fieldClass, spkError && invalidClass)}
                    />
                    <p
                        id={id('spk-hint')}
                        className="text-foreground/70 text-xs"
                    >
                        {t('work_session.dialog.spk_hint')}
                    </p>
                    <InputError
                        id={id('spk-error')}
                        className="text-xs"
                        message={spkError}
                    />
                </Field>

                <Field>
                    <Label htmlFor={id('date')}>
                        {t('work_session.dialog.date_label')}
                    </Label>
                    <DateField
                        id={id('date')}
                        value={date}
                        onChange={setDate}
                        disabled={request.processing}
                        aria-invalid={dateError ? true : undefined}
                        aria-describedby={
                            [
                                dateError ? id('date-error') : null,
                                id('date-hint'),
                            ]
                                .filter(Boolean)
                                .join(' ') || undefined
                        }
                    />
                    <p
                        id={id('date-hint')}
                        className="text-foreground/70 text-xs"
                    >
                        {t('work_session.dialog.date_hint')}
                    </p>
                    <InputError
                        id={id('date-error')}
                        className="text-xs"
                        message={dateError}
                    />
                </Field>

                <DialogFooter className="flex-row justify-end gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        disabled={request.processing}
                        onClick={onClose}
                        className="min-h-11 flex-1 disabled:opacity-45 sm:flex-none"
                    >
                        {t('work_session.dialog.back')}
                    </Button>
                    <Button
                        type="submit"
                        disabled={request.processing || empty}
                        className="min-h-11 flex-1 disabled:opacity-45 sm:flex-none"
                    >
                        {request.processing
                            ? t('work_session.dialog.open_submitting')
                            : t('work_session.dialog.open_submit')}
                    </Button>
                </DialogFooter>
            </form>
        </>
    );
}
