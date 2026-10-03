import { useForm } from '@inertiajs/react';
import { useId, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import AssetChildItemStatusController from '@/actions/App/Http/Controllers/Assets/AssetChildItemStatusController';
import { PreviewRow } from '@/components/assets/preview-row';
import { StatusBadge } from '@/components/assets/status-badge';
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
import {
    Field,
    fieldClass,
    FormErrorBox,
    formLevelErrors,
    invalidClass,
} from './form-parts';
import type { ChildItemAsset, ChildItemB, ComponentStatus } from './types';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    asset: ChildItemAsset;
    item: ChildItemB;
    /** `child_item_b_options.statuses`: yang boleh dipilih manual. */
    statuses: ComponentStatus[];
};

/** Bidang yang punya tempatnya sendiri; sisanya (mis. expected_status_id, asset) masuk kotak form. */
const FIELD_KEYS = ['status_id', 'note'];

/**
 * Dialog Ubah Status Komponen (Item Anak Tipe B, BR-63, BR-64, BR-68,
 * checkpoint 4.5b). Pola dialog Ubah Status aset, tetapi status induk tidak
 * berubah dan pratinjau hanya memuat satu baris: apakah komponen ikut
 * hitungan per biji, dibaca dari penanda `dihitung_aset_aktif` status
 * terpilih (BR-165). Status yang dilihat pengguna dibekukan saat dialog dibuka
 * dan dikirim sebagai `expected_status_id`, jadi server menolak bila statusnya
 * sudah berubah (`stale_status`). Tidak ada peringatan lunak: penanda
 * mengunci transaksi tidak berlaku untuk komponen.
 */
export function ComponentStatusDialog({
    open,
    onOpenChange,
    asset,
    item,
    statuses,
}: Props) {
    const t = useTranslation();
    const [processing, setProcessing] = useState(false);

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
                    processing && '[&>button]:hidden',
                )}
            >
                <DialogHeader>
                    <DialogTitle className="text-[15px] font-bold">
                        {t('child_item_b.status_dialog.title', {
                            name: item.name,
                        })}
                    </DialogTitle>
                    <DialogDescription className="text-foreground text-[13px]">
                        {t('child_item_b.status_dialog.subtitle')}
                    </DialogDescription>
                </DialogHeader>

                <StatusForm
                    asset={asset}
                    item={item}
                    statuses={statuses}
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
    asset: ChildItemAsset;
    item: ChildItemB;
    statuses: ComponentStatus[];
    processing: boolean;
    setProcessing: (processing: boolean) => void;
    onCancel: () => void;
    onSaved: () => void;
};

function StatusForm({
    asset,
    item,
    statuses,
    processing,
    setProcessing,
    onCancel,
    onSaved,
}: FormProps) {
    const t = useTranslation();
    const uid = useId();
    const submitting = useRef(false);
    // Dibekukan saat dialog dibuka: status yang dilihat pengguna, bukan yang terkini dari prop.
    // Badge "Status saat ini", penyaring pilihan, dan expected_status_id memakainya.
    const [seenStatus] = useState(item.status);
    const expectedStatusId = seenStatus?.id ?? '';

    const form = useForm({ status_id: '', note: '' });
    const { data, setData, errors } = form;
    const busy = processing || form.processing;

    // Status sekarang tidak ditawarkan lagi; bila pilihan hilang dari daftar, kembali kosong.
    const options = statuses.filter((status) => status.id !== expectedStatusId);
    const selected = options.find((status) => status.id === data.status_id);

    const id = (name: string) => `${uid}-${name}`;
    const describedBy = (name: 'status_id' | 'note') =>
        errors[name] ? id(`${name}-error`) : undefined;

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (busy || submitting.current) {
            return;
        }

        submitting.current = true;

        form.transform((current) => ({
            status_id: current.status_id,
            expected_status_id: expectedStatusId,
            note: current.note,
        }));

        form.post(
            AssetChildItemStatusController.store.url([asset.id, item.id]),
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
                title={t('child_item_b.status_dialog.error_title')}
                messages={formLevelErrors(errors, FIELD_KEYS)}
            />

            <div className="grid gap-2">
                <span
                    id={id('current-label')}
                    className="text-foreground text-sm font-bold"
                >
                    {t('child_item_b.status_dialog.current_status')}
                </span>
                <div
                    role="group"
                    aria-labelledby={id('current-label')}
                    className="bg-surface flex min-h-11 items-center px-2.5 py-1.5"
                >
                    {seenStatus ? (
                        <StatusBadge status={seenStatus} />
                    ) : (
                        <span className="text-foreground text-sm">
                            {t('asset_detail.empty_value')}
                        </span>
                    )}
                </div>
            </div>

            <Field>
                <Label htmlFor={id('status_id')}>
                    {t('child_item_b.status_dialog.new_status')}
                </Label>
                <select
                    id={id('status_id')}
                    value={selected ? data.status_id : ''}
                    onChange={(event) =>
                        setData('status_id', event.target.value)
                    }
                    required
                    aria-invalid={errors.status_id ? true : undefined}
                    aria-describedby={describedBy('status_id')}
                    className={cn(fieldClass, errors.status_id && invalidClass)}
                >
                    <option value="">
                        {t('child_item_b.status_dialog.status_placeholder')}
                    </option>
                    {options.map((status) => (
                        <option key={status.id} value={status.id}>
                            {status.name}
                        </option>
                    ))}
                </select>
                <InputError
                    id={id('status_id-error')}
                    className="text-xs"
                    message={errors.status_id}
                />
            </Field>

            <Field>
                <Label htmlFor={id('note')}>
                    {t('child_item_b.status_dialog.note')}
                </Label>
                <textarea
                    id={id('note')}
                    rows={4}
                    maxLength={1000}
                    required
                    value={data.note}
                    placeholder={t(
                        'child_item_b.status_dialog.note_placeholder',
                    )}
                    onChange={(event) => setData('note', event.target.value)}
                    aria-invalid={errors.note ? true : undefined}
                    aria-describedby={describedBy('note')}
                    className={cn(
                        fieldClass,
                        'placeholder:text-foreground/70',
                        errors.note && invalidClass,
                    )}
                />
                <InputError
                    id={id('note-error')}
                    className="text-xs"
                    message={errors.note}
                />
            </Field>

            <section className="grid gap-2">
                <h3 className="text-foreground text-[15px] font-bold">
                    {t('child_item_b.status_dialog.preview_title')}
                </h3>
                <dl className="grid gap-1.5">
                    <PreviewRow
                        label={t('child_item_b.status_dialog.counts_in_pieces')}
                        value={
                            selected === undefined
                                ? t('asset_detail.empty_value')
                                : t(
                                      selected.dihitung_aset_aktif
                                          ? 'asset_status_change.yes'
                                          : 'asset_status_change.no',
                                  )
                        }
                    />
                </dl>
            </section>

            <DialogFooter className="flex-row justify-end gap-2">
                <Button
                    type="button"
                    variant="outline"
                    disabled={busy}
                    onClick={onCancel}
                    className="min-h-11 flex-1 disabled:opacity-45 sm:flex-none"
                >
                    {t('child_item.form.cancel')}
                </Button>
                <Button
                    type="submit"
                    disabled={busy}
                    className="min-h-11 flex-1 disabled:opacity-45 sm:flex-none"
                >
                    {busy
                        ? t('child_item.form.saving')
                        : t('child_item.form.save')}
                </Button>
            </DialogFooter>
        </form>
    );
}
