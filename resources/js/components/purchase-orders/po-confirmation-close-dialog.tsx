import { useForm } from '@inertiajs/react';
import { FileText } from 'lucide-react';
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
import { PoClosingSchedulesField } from '@/components/purchase-orders/po-closing-schedules-field';
import type {
    PoClosingSchedules,
    PoIssueLimits,
} from '@/components/purchase-orders/types';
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
import { formatFileSize } from '@/lib/format';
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
        /** Usulan status vendor menunggu yang akan ditolak otomatis; angka server, dibekukan saat dibuka. Null/0 = tanpa pemberitahuan. */
        pending_proposal_count: number | null;
    };
    limits: PoIssueLimits;
    /** Keadaan jadwal aset PO (6.11e), petunjuk server; dibekukan saat dibuka. Null = tanpa kotak "Perbarui jadwal". */
    schedules?: PoClosingSchedules | null;
    restoreFocusTo?: RefObject<HTMLElement | null>;
};

/** Kunci galat yang punya tempatnya sendiri; sisanya (`closing`, `expected_revision`) masuk kotak galat form. */
const FIELD_KEYS = ['confirmation_scan'];

/**
 * Dialog Unggah Draft Konfirmasi bertanda tangan = Tutup PO (SCR-G12, checkpoint 6.11b, Q-G3; `POST
 * purchase-orders/{id}/confirmation/scan`, multipart). Centang "ini scan yang benar dan tidak dapat diganti" wajib, nomor PO
 * tampil, dan bila `pending_proposal_count` > 0 ada pemberitahuan netral bahwa usulan menunggu akan ditolak otomatis. Badan
 * persis {confirmation_scan, expected_revision}; id, revisi, status, dan angka usulan DIBEKUKAN saat dibuka. Konflik tampak sukses
 * bagi `useForm` (302 + toast), jadi dialog menutup HANYA bila `purchase_order.status` di props berubah (G-290 T2). 413 lewat
 * `onHttpException`; ukuran tidak dicek di klien. Kunci galat: `confirmation_scan`, `closing` (Draft Konfirmasi belum terbit),
 * `schedules`.
 *
 * 6.11e: kotak "Perbarui jadwal aset PO ini" (tidak dicentang bawaan) hanya bila `schedules.advance_count` > 0. Dicentang = badan
 * ditambah `update_schedules: '1'` dan `expected_schedules[asset_id]` dari tenggat yang DIBEKUKAN saat dibuka. Bila kirim gagal
 * dan prop `schedules` lalu berbeda, daftar dibekukan ulang dari prop baru, centang dikosongkan, dan catatan singkat tampil
 * (pengguna menyetujui ulang). Klien tidak menghitung tanggal.
 */
export function PoConfirmationCloseDialog({
    open,
    onOpenChange,
    order,
    limits,
    schedules = null,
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
                <CloseForm
                    order={order}
                    limits={limits}
                    schedules={schedules}
                    processing={processing}
                    setProcessing={setProcessing}
                    onClose={() => onOpenChange(false)}
                />
            </DialogContent>
        </Dialog>
    );
}

function CloseForm({
    order,
    limits,
    schedules,
    processing,
    setProcessing,
    onClose,
}: {
    order: Props['order'];
    limits: PoIssueLimits;
    schedules: PoClosingSchedules | null;
    processing: boolean;
    setProcessing: (processing: boolean) => void;
    onClose: () => void;
}) {
    const t = useTranslation();
    const uid = useId();
    const submitting = useRef(false);
    const [seen] = useState(order);
    const [confirmed, setConfirmed] = useState(false);
    const [tooLarge, setTooLarge] = useState(false);
    const [frozen, setFrozen] = useState(schedules);
    const [updateSchedules, setUpdateSchedules] = useState(false);
    const [schedulesChanged, setSchedulesChanged] = useState(false);
    const [attempted, setAttempted] = useState(false);

    // Hanya sesudah kirim yang tidak menutup PO (status sama): keadaan jadwal baru dari server menggantikan yang dibekukan.
    if (
        attempted &&
        order.status === seen.status &&
        JSON.stringify(schedules) !== JSON.stringify(frozen)
    ) {
        setFrozen(schedules);
        setUpdateSchedules(false);
        setSchedulesChanged(true);
    }

    const form = useForm<{ confirmation_scan: File | null }>({
        confirmation_scan: null,
    });
    const { data, setData, errors } = form;
    const busy = processing || form.processing;
    const file = data.confirmation_scan;
    const complete = file !== null && confirmed;
    const maxSize = formatFileSize(limits.max_kb * 1024);
    const types = limits.extensions
        .map((extension) => extension.toUpperCase())
        .join(', ');
    const percent = form.progress?.percentage ?? 0;
    const id = (name: string) => `${uid}-${name}`;

    const fileError =
        errors.confirmation_scan ??
        (tooLarge
            ? t('purchase_order.confirmation.upload.too_large', {
                  max: maxSize,
              })
            : '');

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (busy || submitting.current || !complete) {
            return;
        }

        submitting.current = true;
        setTooLarge(false);

        setAttempted(true);

        const ticked =
            updateSchedules && frozen !== null && frozen.advance_count > 0;

        form.transform((current) => ({
            confirmation_scan: current.confirmation_scan,
            expected_revision: seen.revision,
            ...(ticked
                ? {
                      update_schedules: '1',
                      expected_schedules: Object.fromEntries(
                          frozen.items
                              .filter((item) => item.outcome === 'advance')
                              .map((item) => [item.asset_id, item.next_due_at]),
                      ),
                  }
                : {}),
        }));

        form.post(PurchaseOrderController.closeWithConfirmation(seen.id).url, {
            forceFormData: true,
            preserveScroll: true,
            preserveState: true,
            onStart: () => setProcessing(true),
            onSuccess: (page) => {
                const status = (
                    page.props as { purchase_order?: { status?: string } }
                ).purchase_order?.status;

                // Tutup hanya bila status berubah (Ditutup); status sama = konflik, dialog tetap terbuka.
                if (status !== undefined && status !== seen.status) {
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
                <DialogTitle className="text-[15px] font-bold">
                    {t('purchase_order.confirmation.upload.title')}
                </DialogTitle>
                <DialogDescription className="text-foreground text-[13px]">
                    {t('purchase_order.confirmation.upload.description')}
                </DialogDescription>
            </DialogHeader>

            <form onSubmit={submit} noValidate className="flex flex-col gap-5">
                <FormErrorBox
                    title={t('purchase_order.confirmation.upload.error_title')}
                    messages={formLevelErrors(errors, FIELD_KEYS)}
                />

                <p className="font-mono text-[13px] font-bold break-all">
                    {seen.po_number}
                </p>

                {seen.pending_proposal_count !== null &&
                    seen.pending_proposal_count > 0 && (
                        <p
                            role="note"
                            className="bg-surface text-foreground px-3 py-2.5 text-[13px]"
                        >
                            {t(
                                'purchase_order.confirmation.upload.proposals_note',
                                { count: seen.pending_proposal_count },
                            )}
                        </p>
                    )}

                <Field>
                    <Label htmlFor={id('confirmation_scan')}>
                        {t('purchase_order.confirmation.upload.file_label')}
                    </Label>
                    <input
                        id={id('confirmation_scan')}
                        type="file"
                        accept={limits.extensions
                            .map((extension) => `.${extension}`)
                            .join(',')}
                        disabled={busy}
                        onChange={(event) => {
                            setTooLarge(false);
                            setData(
                                'confirmation_scan',
                                event.target.files?.[0] ?? null,
                            );
                        }}
                        required
                        aria-invalid={fileError ? true : undefined}
                        aria-describedby={
                            [
                                fileError
                                    ? id('confirmation_scan-error')
                                    : null,
                                id('confirmation_scan-hint'),
                            ]
                                .filter(Boolean)
                                .join(' ') || undefined
                        }
                        className={cn(fieldClass, fileError && invalidClass)}
                    />
                    <p
                        id={id('confirmation_scan-hint')}
                        className="text-foreground/70 text-xs"
                    >
                        {t('purchase_order.confirmation.upload.file_hint', {
                            types,
                            max: maxSize,
                        })}
                    </p>
                    <InputError
                        id={id('confirmation_scan-error')}
                        className="text-xs"
                        message={fileError}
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

                {schedulesChanged && (
                    <p
                        role="status"
                        className="bg-surface text-foreground px-3 py-2.5 text-[13px]"
                    >
                        {frozen !== null && frozen.advance_count > 0
                            ? t(
                                  'purchase_order.confirmation.upload.schedules.changed',
                              )
                            : t(
                                  'purchase_order.confirmation.upload.schedules.changed_none',
                              )}
                    </p>
                )}

                {frozen !== null && frozen.advance_count > 0 && (
                    <PoClosingSchedulesField
                        schedules={frozen}
                        checked={updateSchedules}
                        disabled={busy}
                        onChange={setUpdateSchedules}
                    />
                )}

                <label className="text-foreground flex items-start gap-2 text-[13px]">
                    <input
                        type="checkbox"
                        checked={confirmed}
                        disabled={busy}
                        onChange={(event) => setConfirmed(event.target.checked)}
                        className="accent-primary mt-0.5 size-5 shrink-0"
                    />
                    <span>
                        {t('purchase_order.confirmation.upload.confirm_scan', {
                            number: seen.po_number,
                        })}
                    </span>
                </label>

                <p className="bg-surface text-foreground px-3 py-2.5 text-[13px]">
                    {t('purchase_order.confirmation.upload.warning')}
                </p>

                {busy && (
                    <div
                        role="progressbar"
                        aria-label={t(
                            'purchase_order.confirmation.upload.uploading',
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
                            {t('purchase_order.confirmation.upload.uploading', {
                                percent,
                            })}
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
                        {t('purchase_order.confirmation.upload.close')}
                    </Button>
                    <Button
                        type="submit"
                        disabled={busy || !complete}
                        className="min-h-11 flex-1 disabled:opacity-45 sm:flex-none"
                    >
                        {busy
                            ? t('purchase_order.confirmation.upload.submitting')
                            : t('purchase_order.confirmation.upload.submit')}
                    </Button>
                </DialogFooter>
            </form>
        </>
    );
}
