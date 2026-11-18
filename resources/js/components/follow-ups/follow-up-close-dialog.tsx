import { useForm } from '@inertiajs/react';
import { useId, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import FollowUpController from '@/actions/App/Http/Controllers/Maintenance/FollowUpController';
import {
    Field,
    fieldClass,
    FormErrorBox,
    formLevelErrors,
    invalidClass,
} from '@/components/assets/child-items/form-parts';
import type { CloseTarget } from '@/components/follow-ups/follow-up-row-parts';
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

/** Batas catatan penutupan (`FollowUpCloser::NOTE_MAX`); server menegakkan, klien hanya petunjuk. */
const NOTE_MAX = 1000;

const FIELD_KEYS = ['note'];

type Props = {
    open: boolean;
    /** Ringkasan baris yang dibekukan saat tombol Tutup diklik; null saat tertutup. */
    target: CloseTarget | null;
    /** Daftar sedang dimuat ulang (`follow_ups` belum ada): Kirim ditahan supaya tidak ada POST kedua. */
    waiting: boolean;
    onClose: () => void;
    /** Mengembalikan fokus (tombol Tutup baru bila ada, selain itu judul halaman). */
    onCloseAutoFocus: (event: Event) => void;
};

/**
 * Dialog Tutup Tindak Lanjut (6.10b, SCR-G11, DA-6.10b-7). Dirender di TINGKAT HALAMAN, saudara `<DeferredList>`: daftar
 * kembali ke kerangka sesudah POST (prop tertunda dibuang saat pengalihan), jadi dialog tidak boleh hidup di dalamnya.
 * Kapan dialog menutup DITURUNKAN pemanggil dari prop `follow_ups` pada setiap render, bukan diputuskan di `onSuccess`
 * (konflik 302 dan "coba lagi" 303 tampak sukses bagi `useForm`). Badan persis `{note}` mentah (server memangkas). Tidak
 * dapat ditutup di tengah pengiriman.
 */
export function FollowUpCloseDialog({
    open,
    target,
    waiting,
    onClose,
    onCloseAutoFocus,
}: Props) {
    const [processing, setProcessing] = useState(false);

    const handleOpenChange = (next: boolean) => {
        if (!next && !processing) {
            onClose();
        }
    };

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogContent
                onCloseAutoFocus={onCloseAutoFocus}
                className={cn(
                    'bg-ground gap-5 p-6 sm:max-w-[560px]',
                    processing && '[&>button]:hidden',
                )}
            >
                {/* Isi hanya ada saat terbuka: isian mulai bersih di setiap pembukaan. */}
                {target !== null && (
                    <CloseForm
                        target={target}
                        waiting={waiting}
                        processing={processing}
                        setProcessing={setProcessing}
                        onClose={onClose}
                    />
                )}
            </DialogContent>
        </Dialog>
    );
}

function CloseForm({
    target,
    waiting,
    processing,
    setProcessing,
    onClose,
}: {
    target: CloseTarget;
    waiting: boolean;
    processing: boolean;
    setProcessing: (processing: boolean) => void;
    onClose: () => void;
}) {
    const t = useTranslation();
    const uid = useId();
    const submitting = useRef(false);
    // Dibekukan saat dialog dibuka: id dan teks tidak dibaca dari prop sesudahnya.
    const [seen] = useState(target);
    const form = useForm({ note: '' });
    const { data, setData, errors } = form;
    const busy = processing || form.processing;
    const empty = data.note.trim() === '';
    const id = (name: string) => `${uid}-${name}`;

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (busy || waiting || submitting.current || empty) {
            return;
        }

        submitting.current = true;

        form.post(FollowUpController.close({ followUpItem: seen.id }).url, {
            preserveScroll: true,
            // Konflik = 302 + toast, "coba lagi" = 303 + toast: state dipertahankan supaya catatan tidak hilang.
            preserveState: true,
            onStart: () => setProcessing(true),
            onFinish: () => {
                submitting.current = false;
                setProcessing(false);
            },
        });
    };

    return (
        <>
            <DialogHeader>
                <DialogTitle className="text-[15px] font-bold break-words">
                    {t('follow_up.dialog.title', { asset: seen.assetNumber })}
                </DialogTitle>
                <DialogDescription className="text-foreground text-[13px] break-words">
                    {t('follow_up.dialog.description', {
                        asset: `${seen.assetNumber} · ${seen.assetName}`,
                        origin: seen.originLabel,
                        status: seen.proposedStatusName,
                    })}
                </DialogDescription>
            </DialogHeader>

            <p
                role="note"
                className="bg-surface text-foreground px-3 py-2.5 text-[13px]"
            >
                {t('follow_up.dialog.notice')}
            </p>

            <form onSubmit={submit} noValidate className="flex flex-col gap-5">
                <FormErrorBox
                    title={t('follow_up.dialog.error_title')}
                    messages={formLevelErrors(errors, FIELD_KEYS)}
                />

                <Field>
                    <Label htmlFor={id('note')}>
                        {t('follow_up.dialog.note_label')}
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
                            {t('follow_up.dialog.note_hint')}
                        </p>
                        <p>
                            {t('follow_up.dialog.counter', {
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

                {waiting && (
                    <p role="status" className="text-foreground/70 text-xs">
                        {t('follow_up.dialog.waiting')}
                    </p>
                )}

                <DialogFooter className="flex-row justify-end gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        disabled={busy}
                        onClick={onClose}
                        className="min-h-11 flex-1 disabled:opacity-45 sm:flex-none"
                    >
                        {t('follow_up.dialog.back')}
                    </Button>
                    <Button
                        type="submit"
                        disabled={busy || waiting || empty}
                        className="min-h-11 flex-1 disabled:opacity-45 sm:flex-none"
                    >
                        {busy
                            ? t('follow_up.dialog.saving')
                            : t('follow_up.dialog.confirm')}
                    </Button>
                </DialogFooter>
            </form>
        </>
    );
}
