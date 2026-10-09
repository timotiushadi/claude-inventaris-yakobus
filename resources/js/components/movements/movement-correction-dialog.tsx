import { useForm } from '@inertiajs/react';
import { useId, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import AssetTransferCancellationController from '@/actions/App/Http/Controllers/Assets/AssetTransferCancellationController';
import {
    Field,
    fieldClass,
    FormErrorBox,
    formLevelErrors,
    invalidClass,
} from '@/components/assets/child-items/form-parts';
import InputError from '@/components/input-error';
import type { MovementRow } from '@/components/movements/movement-table';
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
import { formatDateTimeWib } from '@/lib/format';
import { useTranslation } from '@/lib/translations';
import { cn } from '@/lib/utils';

/** `correction_options` dari server (alasan aktif setenant); null tanpa wewenang `asset.move`. */
export type CorrectionOptions = {
    reasons: { id: string; name: string }[];
};

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** Baris yang dikoreksi; dibekukan oleh pemanggil saat dialog dibuka. */
    row: MovementRow;
    options: CorrectionOptions;
};

/** Bidang yang punya tempatnya sendiri; sisanya (transfer, audit_period_confirmed) masuk kotak form. */
const FIELD_KEYS = ['master_transfer_reason_id'];

/**
 * Dialog Koreksi Pemindahan (SCR-F09, checkpoint 5.2, BR-143, G-84). Dibuka
 * dari baris Riwayat Pemindahan (SCR-F01). Server yang menegakkan aturan
 * (pemindahan terbaru, belum dibatalkan, Ruangan asal masih layak, dst.);
 * dialog hanya menampilkan galatnya dan tetap terbuka bila ada galat.
 * Konflik data basi (bukan lagi yang terbaru, sudah dikoreksi) dijawab server
 * dengan toast info tanpa galat kolom, sehingga dialog menutup. Dialog
 * Konfirmasi Periode Audit (BR-142) belum dirender: kontrak G-71 selalu
 * menjawab "tidak berjalan" sampai Fase 7.
 */
export function MovementCorrectionDialog({
    open,
    onOpenChange,
    row,
    options,
}: Props) {
    const t = useTranslation();
    const [processing, setProcessing] = useState(false);

    // Dialog tidak boleh ditutup di tengah pengiriman.
    const handleOpenChange = (next: boolean) => {
        if (!processing) {
            onOpenChange(next);
        }
    };

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogContent
                className={cn(
                    'bg-ground max-h-[90vh] max-w-full gap-5 overflow-y-auto p-6 sm:max-w-[700px]',
                    // Tombol X bawaan tidak boleh tampak aktif saat dialog terkunci.
                    processing && '[&>button]:hidden',
                )}
            >
                <DialogHeader>
                    <DialogTitle className="text-[15px] font-bold">
                        {t('movement_correction.title', {
                            number: row.asset.asset_number,
                        })}
                    </DialogTitle>
                    <DialogDescription className="text-foreground text-[13px]">
                        {t('movement_correction.subtitle')}
                    </DialogDescription>
                </DialogHeader>

                {/* Isi hanya ada saat dialog terbuka, jadi isian mulai bersih di setiap pembukaan. */}
                <CorrectionForm
                    row={row}
                    options={options}
                    processing={processing}
                    setProcessing={setProcessing}
                    onCancel={() => handleOpenChange(false)}
                    onSaved={() => onOpenChange(false)}
                />
            </DialogContent>
        </Dialog>
    );
}

type FormProps = {
    row: MovementRow;
    options: CorrectionOptions;
    processing: boolean;
    setProcessing: (processing: boolean) => void;
    onCancel: () => void;
    onSaved: () => void;
};

function CorrectionForm({
    row,
    options,
    processing,
    setProcessing,
    onCancel,
    onSaved,
}: FormProps) {
    const t = useTranslation();
    const uid = useId();
    const submitting = useRef(false);
    // Dibekukan saat dialog dibuka: ringkasan baris yang dilihat pengguna, bukan yang terkini dari prop.
    const [seen] = useState(row);

    const form = useForm({ master_transfer_reason_id: '' });
    const { data, setData, errors } = form;
    const busy = processing || form.processing;

    const { reasons } = options;
    const reasonChosen = reasons.some(
        (reason) => reason.id === data.master_transfer_reason_id,
    );

    const id = (name: string) => `${uid}-${name}`;

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (busy || submitting.current || !reasonChosen) {
            return;
        }

        submitting.current = true;

        form.post(
            AssetTransferCancellationController.store({
                asset: seen.asset.id,
                transfer: seen.id,
            }).url,
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setProcessing(true),
                onSuccess: onSaved,
                onFinish: () => {
                    submitting.current = false;
                    setProcessing(false);
                },
            },
        );
    };

    return (
        <form onSubmit={submit} className="flex flex-col gap-5" noValidate>
            <FormErrorBox
                title={t('movement_correction.error_title')}
                messages={formLevelErrors(errors, FIELD_KEYS)}
            />

            <div className="grid gap-2">
                <span
                    id={id('summary-label')}
                    className="text-foreground text-sm font-bold"
                >
                    {t('movement_correction.summary')}
                </span>
                <div
                    role="group"
                    aria-labelledby={id('summary-label')}
                    className="bg-surface text-foreground grid gap-1 px-2.5 py-2 text-sm"
                >
                    <span className="font-mono text-xs">
                        {seen.asset.asset_number}
                    </span>
                    <span>{seen.asset.name}</span>
                    <span className="font-bold">
                        {t('movement_history.transition', {
                            from: seen.from_room,
                            to: seen.to_room,
                        })}
                    </span>
                    <span className="text-[13px]">
                        {seen.reason}
                        {' · '}
                        {t('movement_history.by', { name: seen.actor })}
                        {' · '}
                        <time dateTime={seen.occurred_at}>
                            {formatDateTimeWib(seen.occurred_at)}
                        </time>
                    </span>
                </div>
                <p className="text-foreground text-[13px] font-bold">
                    {t('movement_correction.returns_to', {
                        room: seen.from_room,
                    })}
                </p>
            </div>

            {reasons.length > 0 ? (
                <>
                    <Field>
                        <Label htmlFor={id('master_transfer_reason_id')}>
                            {t('movement_correction.reason')}
                        </Label>
                        <select
                            id={id('master_transfer_reason_id')}
                            value={
                                reasonChosen
                                    ? data.master_transfer_reason_id
                                    : ''
                            }
                            onChange={(event) =>
                                setData(
                                    'master_transfer_reason_id',
                                    event.target.value,
                                )
                            }
                            required
                            aria-invalid={
                                errors.master_transfer_reason_id
                                    ? true
                                    : undefined
                            }
                            aria-describedby={
                                errors.master_transfer_reason_id
                                    ? id('master_transfer_reason_id-error')
                                    : undefined
                            }
                            className={cn(
                                fieldClass,
                                errors.master_transfer_reason_id &&
                                    invalidClass,
                            )}
                        >
                            <option value="">
                                {t('movement_correction.reason_placeholder')}
                            </option>
                            {reasons.map((reason) => (
                                <option key={reason.id} value={reason.id}>
                                    {reason.name}
                                </option>
                            ))}
                        </select>
                        <InputError
                            id={id('master_transfer_reason_id-error')}
                            className="text-xs"
                            message={errors.master_transfer_reason_id}
                        />
                    </Field>

                    <section
                        aria-labelledby={id('notice-title')}
                        className="bg-surface grid gap-1.5 px-3 py-2.5"
                    >
                        <h3
                            id={id('notice-title')}
                            className="text-foreground text-[13px] font-bold"
                        >
                            {t('movement_correction.notice.title')}
                        </h3>
                        <ul className="text-foreground list-disc pl-5 text-[13px]">
                            <li>
                                {t('movement_correction.notice.append_only')}
                            </li>
                            <li>
                                {t(
                                    'movement_correction.notice.number_unchanged',
                                )}
                            </li>
                        </ul>
                    </section>

                    <DialogFooter className="flex-row justify-end gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            disabled={busy}
                            onClick={onCancel}
                            className="min-h-11 flex-1 disabled:opacity-45 sm:flex-none"
                        >
                            {t('movement_correction.cancel')}
                        </Button>
                        <Button
                            type="submit"
                            disabled={busy || !reasonChosen}
                            className="min-h-11 flex-1 disabled:opacity-45 sm:flex-none"
                        >
                            {busy
                                ? t('movement_correction.saving')
                                : t('movement_correction.save')}
                        </Button>
                    </DialogFooter>
                </>
            ) : (
                <>
                    <div className="bg-surface text-foreground px-3 py-2.5 text-[13px]">
                        <p>{t('movement_correction.no_reason')}</p>
                    </div>
                    <DialogFooter className="flex-row justify-end gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onCancel}
                            className="min-h-11 flex-1 sm:flex-none"
                        >
                            {t('movement_correction.close')}
                        </Button>
                    </DialogFooter>
                </>
            )}
        </form>
    );
}
