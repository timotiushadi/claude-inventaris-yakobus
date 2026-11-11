import { useEffect, useState } from 'react';
import type { FormEvent, RefObject } from 'react';
import WorkSessionController from '@/actions/App/Http/Controllers/PurchaseOrders/WorkSessionController';
import { FormErrorBox } from '@/components/assets/child-items/form-parts';
import { useWorkSessionRequest } from '@/components/purchase-orders/work-sessions/use-work-session-request';
import { WorkSessionDialog } from '@/components/purchase-orders/work-sessions/work-session-dialog';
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
    /** Penutup dialog; `closedSession` benar bila sesi baru saja ditutup (baris dan pemicunya hilang dari daftar). */
    onClose: (closedSession: boolean) => void;
    /** Dibekukan pemanggil saat dialog dibuka: id PO, id sesi, dan SPK. */
    target: { orderId: string; sessionId: string; spk: string };
    onChanged: () => void;
    restoreFocusTo?: RefObject<HTMLElement | null>;
};

/**
 * Dialog Tutup Sesi (SCR-G09, checkpoint 6.7c): penutupan bersifat akhir. Menutup sendiri setelah sukses; konflik usang
 * (mis. sudah ditutup) tampil sebagai pesan dengan dialog tetap terbuka dan daftar dimuat ulang. Tidak ada token di sini.
 */
export function WorkSessionCloseDialog({
    open,
    onClose,
    target,
    onChanged,
    restoreFocusTo,
}: Props) {
    const [locked, setLocked] = useState(false);

    return (
        <WorkSessionDialog
            open={open}
            onOpenChange={(next) => {
                if (!next) {
                    onClose(false);
                }
            }}
            locked={locked}
            restoreFocusTo={restoreFocusTo}
        >
            <CloseForm
                target={target}
                setLocked={setLocked}
                onClose={onClose}
                onChanged={onChanged}
            />
        </WorkSessionDialog>
    );
}

function CloseForm({
    target,
    setLocked,
    onClose,
    onChanged,
}: {
    target: Props['target'];
    setLocked: (locked: boolean) => void;
    onClose: Props['onClose'];
    onChanged: () => void;
}) {
    const t = useTranslation();
    const [seen] = useState(target);
    const request = useWorkSessionRequest<unknown>();

    useEffect(() => {
        setLocked(request.processing);

        return () => setLocked(false);
    }, [request.processing, setLocked]);

    const submit = async (event: FormEvent) => {
        event.preventDefault();

        if (request.processing) {
            return;
        }

        const result = await request.run(
            WorkSessionController.close({
                purchaseOrder: seen.orderId,
                workSession: seen.sessionId,
            }).url,
            {},
        );

        if (result.ok) {
            onChanged();
            onClose(true);
        } else if (result.stale) {
            onChanged();
        }
    };

    return (
        <>
            <DialogHeader>
                <DialogTitle className="text-[15px] font-bold">
                    {t('work_session.dialog.close_title', { spk: seen.spk })}
                </DialogTitle>
                <DialogDescription className="text-foreground text-[13px]">
                    {t('work_session.dialog.close_body')}
                </DialogDescription>
            </DialogHeader>

            <form onSubmit={submit} noValidate className="flex flex-col gap-5">
                <FormErrorBox
                    title={t('work_session.dialog.close_error_title')}
                    messages={request.message === null ? [] : [request.message]}
                />

                <DialogFooter className="flex-row justify-end gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        disabled={request.processing}
                        onClick={() => onClose(false)}
                        className="min-h-11 flex-1 disabled:opacity-45 sm:flex-none"
                    >
                        {t('work_session.dialog.back')}
                    </Button>
                    <Button
                        type="submit"
                        variant="destructive"
                        disabled={request.processing}
                        className="min-h-11 flex-1 disabled:opacity-45 sm:flex-none"
                    >
                        {request.processing
                            ? t('work_session.dialog.close_working')
                            : t('work_session.dialog.close_confirm')}
                    </Button>
                </DialogFooter>
            </form>
        </>
    );
}
