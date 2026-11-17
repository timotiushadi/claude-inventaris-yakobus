import { useForm } from '@inertiajs/react';
import { useId, useRef, useState } from 'react';
import type { FormEvent, RefObject } from 'react';
import StatusProposalController from '@/actions/App/Http/Controllers/PurchaseOrders/StatusProposalController';
import {
    Field,
    fieldClass,
    FormErrorBox,
    formLevelErrors,
    invalidClass,
} from '@/components/assets/child-items/form-parts';
import InputError from '@/components/input-error';
import type { StatusProposalRow } from '@/components/purchase-orders/types';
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

/** Batas catatan keputusan (`VendorProposalDecider::NOTE_MAX`); server menegakkan, klien hanya petunjuk. */
const NOTE_MAX = 1000;

export type DecisionKind = 'approve' | 'reject';

/** Ringkasan yang DIBEKUKAN saat dialog dibuka (id dan teks tidak dibaca dari prop sesudahnya). */
export type DecisionTarget = {
    orderId: string;
    proposalId: string;
    kind: DecisionKind;
    assetNumber: string;
    assetName: string;
    currentStatus: string;
    proposedStatus: string;
};

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    target: DecisionTarget;
    /** Pemicu yang menerima fokus saat dialog ditutup bila masih ada di DOM. */
    restoreFocusTo: RefObject<HTMLElement | null>;
    /** Cadangan fokus (judul panel) bila pemicu sudah hilang karena baris menjadi final. */
    fallbackFocusTo: RefObject<HTMLElement | null>;
};

const FIELD_KEYS = ['note'];

/**
 * Dialog Setujui/Tolak usulan status vendor (6.9c, DA-6.9c-4): satu komponen untuk dua jenis. Id usulan, PO, dan
 * ringkasan DIBEKUKAN saat dibuka. Badan persis `{note}` mentah (server memangkas). Konflik Inertia (302 + toast) dan
 * gagal konkurensi (303 + toast) tampak SUKSES bagi `useForm`, jadi dialog menutup HANYA bila baris usulan itu sudah
 * final atau hilang dari props (pola G-290 T2); selain itu tetap terbuka dengan catatan utuh. Tidak dapat ditutup di
 * tengah pengiriman.
 */
export function StatusProposalDecisionDialog({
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
                {/* Isi hanya ada saat terbuka: isian mulai bersih di setiap pembukaan. */}
                <DecisionForm
                    target={target}
                    processing={processing}
                    setProcessing={setProcessing}
                    onClose={() => onOpenChange(false)}
                />
            </DialogContent>
        </Dialog>
    );
}

function DecisionForm({
    target,
    processing,
    setProcessing,
    onClose,
}: {
    target: DecisionTarget;
    processing: boolean;
    setProcessing: (processing: boolean) => void;
    onClose: () => void;
}) {
    const t = useTranslation();
    const uid = useId();
    const submitting = useRef(false);
    // Dibekukan saat dialog dibuka.
    const [seen] = useState(target);
    const form = useForm({ note: '' });
    const { data, setData, errors } = form;
    const busy = processing || form.processing;
    const empty = data.note.trim() === '';
    const approve = seen.kind === 'approve';
    const id = (name: string) => `${uid}-${name}`;

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (busy || submitting.current || empty) {
            return;
        }

        submitting.current = true;

        const route = approve
            ? StatusProposalController.approve
            : StatusProposalController.reject;

        form.post(
            route({
                purchaseOrder: seen.orderId,
                statusProposal: seen.proposalId,
            }).url,
            {
                preserveScroll: true,
                // Konflik = 302 + toast pada komponen yang sama: state dipertahankan supaya catatan tidak hilang.
                preserveState: true,
                onStart: () => setProcessing(true),
                onSuccess: (page) => {
                    const rows = (
                        page.props as {
                            status_proposals?: StatusProposalRow[] | null;
                        }
                    ).status_proposals;
                    const row = rows?.find(
                        (candidate) => candidate.id === seen.proposalId,
                    );

                    // Tutup hanya bila baris sudah final atau hilang; selain itu (konflik, galat konkurensi) tetap terbuka.
                    if (
                        rows === null ||
                        rows === undefined ||
                        row === undefined ||
                        row.decision !== 'menunggu'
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

    const asset = `${seen.assetNumber} · ${seen.assetName}`;

    return (
        <>
            <DialogHeader>
                <DialogTitle className="text-[15px] font-bold break-words">
                    {t(
                        approve
                            ? 'status_proposal.dialog.approve_title'
                            : 'status_proposal.dialog.reject_title',
                        { asset: seen.assetNumber },
                    )}
                </DialogTitle>
                <DialogDescription className="text-foreground text-[13px] break-words">
                    {approve
                        ? t('status_proposal.dialog.approve_body', {
                              asset,
                              from: seen.currentStatus,
                              to: seen.proposedStatus,
                          })
                        : t('status_proposal.dialog.reject_body', { asset })}
                </DialogDescription>
            </DialogHeader>

            <form onSubmit={submit} noValidate className="flex flex-col gap-5">
                <FormErrorBox
                    title={t('status_proposal.dialog.error_title')}
                    messages={formLevelErrors(errors, FIELD_KEYS)}
                />

                <Field>
                    <Label htmlFor={id('note')}>
                        {t('status_proposal.dialog.note_label')}
                    </Label>
                    <textarea
                        id={id('note')}
                        value={data.note}
                        maxLength={NOTE_MAX}
                        rows={3}
                        onChange={(event) =>
                            setData('note', event.target.value)
                        }
                        required
                        aria-invalid={errors.note ? true : undefined}
                        aria-describedby={
                            [
                                errors.note ? id('note-error') : null,
                                id('note-hint'),
                            ]
                                .filter(Boolean)
                                .join(' ') || undefined
                        }
                        className={cn(
                            fieldClass,
                            'min-h-20',
                            errors.note && invalidClass,
                        )}
                    />
                    <div className="text-foreground/70 flex justify-between gap-2 text-xs">
                        <p id={id('note-hint')}>
                            {t('status_proposal.dialog.note_hint')}
                        </p>
                        <p>
                            {t('status_proposal.dialog.counter', {
                                count: data.note.length,
                                max: NOTE_MAX,
                            })}
                        </p>
                    </div>
                    <InputError
                        id={id('note-error')}
                        className="text-xs"
                        message={errors.note}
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
                        {t('status_proposal.dialog.back')}
                    </Button>
                    <Button
                        type="submit"
                        variant={approve ? 'default' : 'destructive'}
                        disabled={busy || empty}
                        className="min-h-11 flex-1 disabled:opacity-45 sm:flex-none"
                    >
                        {busy
                            ? t('status_proposal.dialog.saving')
                            : t(
                                  approve
                                      ? 'status_proposal.dialog.confirm_approve'
                                      : 'status_proposal.dialog.confirm_reject',
                              )}
                    </Button>
                </DialogFooter>
            </form>
        </>
    );
}
