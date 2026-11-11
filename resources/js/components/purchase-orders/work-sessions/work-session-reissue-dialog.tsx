import { useEffect, useState } from 'react';
import type { FormEvent, RefObject } from 'react';
import WorkSessionController from '@/actions/App/Http/Controllers/PurchaseOrders/WorkSessionController';
import { FormErrorBox } from '@/components/assets/child-items/form-parts';
import { useWorkSessionRequest } from '@/components/purchase-orders/work-sessions/use-work-session-request';
import {
    IssuedPhase,
    WorkSessionDialog,
} from '@/components/purchase-orders/work-sessions/work-session-dialog';
import type { IssuedLink } from '@/components/purchase-orders/work-sessions/work-session-dialog';
import { Button } from '@/components/ui/button';
import {
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useTranslation } from '@/lib/translations';

type Props = {
    open: boolean;
    onClose: () => void;
    /** Dibekukan pemanggil saat dialog dibuka: id PO, id sesi, dan SPK. */
    target: { orderId: string; sessionId: string; spk: string };
    onChanged: () => void;
    restoreFocusTo?: RefObject<HTMLElement | null>;
};

/**
 * Dialog Terbitkan Ulang Tautan (SCR-G09, checkpoint 6.7c, Q5): menjelaskan bahwa tautan lama mati seketika dan semua
 * perangkat vendor keluar, lalu menampilkan tautan baru SEKALI (fase hasil seperti Buka). Id sesi dibekukan saat dibuka;
 * token hanya di state lokal inner `ReissueForm`.
 */
export function WorkSessionReissueDialog({
    open,
    onClose,
    target,
    onChanged,
    restoreFocusTo,
}: Props) {
    const [locked, setLocked] = useState(false);

    const close = () => {
        setLocked(false);
        onClose();
    };

    return (
        <WorkSessionDialog
            open={open}
            onOpenChange={(next) => {
                if (!next) {
                    close();
                }
            }}
            locked={locked}
            restoreFocusTo={restoreFocusTo}
        >
            <ReissueForm
                target={target}
                setLocked={setLocked}
                onClose={close}
                onChanged={onChanged}
            />
        </WorkSessionDialog>
    );
}

function ReissueForm({
    target,
    setLocked,
    onClose,
    onChanged,
}: {
    target: Props['target'];
    setLocked: (locked: boolean) => void;
    onClose: () => void;
    onChanged: () => void;
}) {
    const t = useTranslation();
    const [seen] = useState(target);
    const [issued, setIssued] = useState<IssuedLink | null>(null);
    const request = useWorkSessionRequest<IssuedLink>();

    useEffect(() => {
        setLocked(request.processing || issued !== null);
    }, [request.processing, issued, setLocked]);

    if (issued !== null) {
        return (
            <IssuedPhase
                title={t('work_session.dialog.result_title_reissue')}
                issued={issued}
                onDone={onClose}
            />
        );
    }

    const submit = async (event: FormEvent) => {
        event.preventDefault();

        if (request.processing) {
            return;
        }

        const result = await request.run(
            WorkSessionController.reissue({
                purchaseOrder: seen.orderId,
                workSession: seen.sessionId,
            }).url,
            {},
        );

        if (result.ok) {
            setIssued({ link: result.data.link, token: result.data.token });
            onChanged();
        } else if (result.stale) {
            onChanged();
        }
    };

    return (
        <>
            <DialogHeader>
                <DialogTitle className="text-[15px] font-bold">
                    {t('work_session.dialog.reissue_title', { spk: seen.spk })}
                </DialogTitle>
                <DialogDescription className="text-foreground text-[13px]">
                    {t('work_session.dialog.reissue_body')}
                </DialogDescription>
            </DialogHeader>

            <form onSubmit={submit} noValidate className="flex flex-col gap-5">
                <FormErrorBox
                    title={t('work_session.dialog.reissue_error_title')}
                    messages={request.message === null ? [] : [request.message]}
                />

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
                        disabled={request.processing}
                        className="min-h-11 flex-1 disabled:opacity-45 sm:flex-none"
                    >
                        {request.processing
                            ? t('work_session.dialog.reissue_working')
                            : t('work_session.dialog.reissue_confirm')}
                    </Button>
                </DialogFooter>
            </form>
        </>
    );
}
