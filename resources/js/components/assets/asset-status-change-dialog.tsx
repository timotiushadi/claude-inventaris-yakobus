import { Form } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';
import { useId, useState } from 'react';
import type { RefObject } from 'react';
import AssetStatusController from '@/actions/App/Http/Controllers/Assets/AssetStatusController';
import { PreviewRow } from '@/components/assets/preview-row';
import { StatusBadge } from '@/components/assets/status-badge';
import type { AssetStatus } from '@/components/assets/status-badge';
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

/** Status yang boleh dipilih manual, sebagaimana dikirim server (`changeable_statuses`). */
export type ChangeableStatus = AssetStatus & { id: string };

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    asset: { id: string; asset_number: string; status: AssetStatus };
    statuses: ChangeableStatus[];
    /**
     * Pemicu yang menerima fokus saat dialog ditutup. Radix Dialog hanya tahu
     * `DialogTrigger`; dialog terkendali yang dibuka dari menu tanpa itu
     * mengembalikan fokus ke <body>.
     */
    restoreFocusTo?: RefObject<HTMLElement | null>;
};

// Garis fokus global (`app.css`) sengaja tidak dihapus (FOUNDATION §9);
// kelas fokus di sini hanya menambah garis tepi.
const fieldClass =
    'bg-surface border-divider text-foreground caret-primary focus-visible:border-primary min-h-11 w-full border px-2.5 py-1.5 text-sm';
const invalidClass = 'border-destructive border-2';

/**
 * Dialog Ubah Status Aset di luar audit (SCR-C16, checkpoint 4.4a, issue #125).
 * Tidak bergantung pada halaman Detail: layar Scan (4.6) memakainya dengan
 * props yang sama. Server yang menegakkan aturan (S-01, ST-P4); dialog hanya
 * menampilkan galatnya dan tetap terbuka bila ada galat. Pratinjau akibat
 * dibaca dari tiga penanda status terpilih (BR-165), bukan dari namanya;
 * peringatan mengunci transaksi bersifat lunak dan tidak memblokir Simpan.
 */
export function AssetStatusChangeDialog({
    open,
    onOpenChange,
    asset,
    statuses,
    restoreFocusTo,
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
                onCloseAutoFocus={(event) => {
                    if (restoreFocusTo?.current) {
                        event.preventDefault();
                        restoreFocusTo.current.focus();
                    }
                }}
                className={cn(
                    'bg-ground max-h-[90vh] max-w-full gap-5 overflow-y-auto p-6 sm:max-w-[700px]',
                    // Tombol X bawaan tidak boleh tampak aktif saat dialog terkunci.
                    processing && '[&>button]:hidden',
                )}
            >
                <DialogHeader>
                    <DialogTitle className="text-[15px] font-bold">
                        {t('asset_status_change.title', {
                            number: asset.asset_number,
                        })}
                    </DialogTitle>
                    <DialogDescription className="text-foreground text-[13px]">
                        {t('asset_status_change.subtitle')}
                    </DialogDescription>
                </DialogHeader>

                {/* Isi hanya ada saat dialog terbuka, jadi pilihan dan catatan mulai bersih di setiap pembukaan. */}
                <StatusChangeForm
                    asset={asset}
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
    asset: Props['asset'];
    statuses: ChangeableStatus[];
    processing: boolean;
    setProcessing: (processing: boolean) => void;
    onCancel: () => void;
    onSaved: () => void;
};

function StatusChangeForm({
    asset,
    statuses,
    processing,
    setProcessing,
    onCancel,
    onSaved,
}: FormProps) {
    const t = useTranslation();
    const uid = useId();
    const statusFieldId = `${uid}-status`;
    const statusErrorId = `${uid}-status-error`;
    const noteFieldId = `${uid}-note`;
    const noteErrorId = `${uid}-note-error`;
    const [chosenId, setChosenId] = useState('');
    const selected = statuses.find((status) => status.id === chosenId);
    // Bila daftar dimuat ulang dan pilihan sudah tak ada, kembali ke kosong.
    const statusId = selected ? chosenId : '';

    const yesNo = (value: boolean | undefined) =>
        value === undefined
            ? t('asset_detail.empty_value')
            : t(value ? 'asset_status_change.yes' : 'asset_status_change.no');

    return (
        <Form
            {...AssetStatusController.store.form(asset.id)}
            options={{ preserveScroll: true }}
            onStart={() => setProcessing(true)}
            onFinish={() => setProcessing(false)}
            onSuccess={onSaved}
            className="flex flex-col gap-5"
        >
            {({ errors, processing: sending }) => {
                const busy = processing || sending;

                return (
                    <>
                        <div className="grid gap-2">
                            <span className="text-foreground text-sm font-bold">
                                {t('asset_status_change.current_status')}
                            </span>
                            <div className="bg-surface flex min-h-11 items-center px-2.5 py-1.5">
                                <StatusBadge status={asset.status} />
                            </div>
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor={statusFieldId}>
                                {t('asset_status_change.new_status')}
                            </Label>
                            <select
                                id={statusFieldId}
                                name="status_id"
                                value={statusId}
                                onChange={(event) =>
                                    setChosenId(event.target.value)
                                }
                                aria-invalid={
                                    errors.status_id ? true : undefined
                                }
                                aria-describedby={
                                    errors.status_id ? statusErrorId : undefined
                                }
                                className={cn(
                                    fieldClass,
                                    errors.status_id && invalidClass,
                                )}
                            >
                                <option value="">
                                    {t(
                                        'asset_status_change.status_placeholder',
                                    )}
                                </option>
                                {statuses.map((status) => (
                                    <option key={status.id} value={status.id}>
                                        {status.name}
                                    </option>
                                ))}
                            </select>
                            <InputError
                                id={statusErrorId}
                                role="alert"
                                className="text-xs"
                                message={errors.status_id}
                            />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor={noteFieldId}>
                                {t('asset_status_change.note')}
                            </Label>
                            <textarea
                                id={noteFieldId}
                                name="note"
                                rows={4}
                                maxLength={1000}
                                placeholder={t(
                                    'asset_status_change.note_placeholder',
                                )}
                                aria-invalid={errors.note ? true : undefined}
                                aria-describedby={
                                    errors.note ? noteErrorId : undefined
                                }
                                className={cn(
                                    fieldClass,
                                    'placeholder:text-foreground/70',
                                    errors.note && invalidClass,
                                )}
                            />
                            <InputError
                                id={noteErrorId}
                                role="alert"
                                className="text-xs"
                                message={errors.note}
                            />
                        </div>

                        <section className="grid gap-2">
                            <h3 className="text-foreground text-[15px] font-bold">
                                {t('asset_status_change.preview_title')}
                            </h3>
                            <dl className="grid gap-1.5">
                                <PreviewRow
                                    label={t(
                                        'asset_status_change.counts_as_active',
                                    )}
                                    value={yesNo(selected?.dihitung_aset_aktif)}
                                />
                                <PreviewRow
                                    label={t(
                                        'asset_status_change.must_be_audited',
                                    )}
                                    value={yesNo(selected?.wajib_diaudit)}
                                />
                                <PreviewRow
                                    label={t(
                                        'asset_status_change.locks_transactions',
                                    )}
                                    value={yesNo(selected?.mengunci_transaksi)}
                                />
                            </dl>
                        </section>

                        {/* Wadah live selalu ada di DOM agar kemunculan peringatan diumumkan pembaca layar; -mt-5 meniadakan celah tambahan saat kosong. */}
                        <div aria-live="polite" className="empty:-mt-5">
                            {selected?.mengunci_transaksi && (
                                <p
                                    role="note"
                                    className="border-warning-600 bg-warning-200 text-warning-800 dark:border-warning-500 dark:bg-warning-900 dark:text-warning-200 flex gap-2 border-y-2 px-3 py-2.5 text-[13px]"
                                >
                                    <TriangleAlert
                                        aria-hidden="true"
                                        className="size-4 shrink-0"
                                    />
                                    {t('asset_status_change.locking_warning')}
                                </p>
                            )}
                        </div>

                        <DialogFooter className="flex-row justify-end gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                disabled={busy}
                                onClick={onCancel}
                                className="min-h-11 flex-1 disabled:opacity-45 sm:flex-none"
                            >
                                {t('asset_status_change.cancel')}
                            </Button>
                            <Button
                                type="submit"
                                disabled={busy}
                                className="min-h-11 flex-1 disabled:opacity-45 sm:flex-none"
                            >
                                {busy
                                    ? t('asset_status_change.saving')
                                    : t('asset_status_change.save')}
                            </Button>
                        </DialogFooter>
                    </>
                );
            }}
        </Form>
    );
}
