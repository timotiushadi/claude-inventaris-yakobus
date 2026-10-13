import { useForm } from '@inertiajs/react';
import { useId, useRef } from 'react';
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
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/lib/translations';
import { cn } from '@/lib/utils';

type Props = {
    transferId: string;
    /** Batas ukuran berkas dalam KB (`config('inventory.grant_document.max_kb')`), hanya petunjuk. */
    maxKb: number;
    acceptedExtensions: string[];
};

const FIELD_KEYS = ['ba_number', 'document'];

/**
 * Blok Unggah BA final (SCR-F12, BR-154, ST-P5). HANYA dirender oleh pemanggilnya bagi yang
 * berwenang dan selama Diajukan (bagi yang lain tidak ada di DOM, bukan nonaktif). Nomor BA
 * diketik di sini (tanggal BA = tanggal langkah Ditutup di Asal, jadi tidak ada isian tanggal).
 * Penegasan: unggah BA final memasang status Dihibahkan dan tidak dapat dibatalkan; unggah hanya
 * sekali. Galat per kolom `ba_number`/`document`, sisanya (konflik, larangan aset) di kotak galat
 * form (`role="alert"`). Kirim ganda dijaga. Batas ukuran/jenis hanya petunjuk: server menegakkan.
 */
export function GrantUploadForm({
    transferId,
    maxKb,
    acceptedExtensions,
}: Props) {
    const t = useTranslation();
    const uid = useId();
    const submitting = useRef(false);
    const form = useForm<{ ba_number: string; document: File | null }>({
        ba_number: '',
        document: null,
    });
    const { data, setData, errors } = form;
    const busy = form.processing;
    const complete = data.ba_number.trim() !== '' && data.document !== null;
    const id = (name: string) => `${uid}-${name}`;

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (busy || submitting.current || !complete) {
            return;
        }

        submitting.current = true;

        form.post(GrantController.uploadDocument(transferId).url, {
            forceFormData: true,
            preserveScroll: true,
            onFinish: () => {
                submitting.current = false;
            },
        });
    };

    return (
        <form
            onSubmit={submit}
            noValidate
            aria-labelledby={id('title')}
            className="flex flex-col gap-4"
        >
            <h2
                id={id('title')}
                className="text-foreground text-sm font-extrabold"
            >
                {t('grant_document.upload.title')}
            </h2>

            <FormErrorBox
                title={t('grant_document.upload.error_title')}
                messages={formLevelErrors(errors, FIELD_KEYS)}
            />

            <Field>
                <Label htmlFor={id('ba_number')}>
                    {t('grant_document.upload.ba_number')}
                </Label>
                <input
                    id={id('ba_number')}
                    type="text"
                    value={data.ba_number}
                    maxLength={100}
                    onChange={(event) =>
                        setData('ba_number', event.target.value)
                    }
                    required
                    aria-invalid={errors.ba_number ? true : undefined}
                    aria-describedby={
                        [
                            errors.ba_number ? id('ba_number-error') : null,
                            id('ba_number-hint'),
                        ]
                            .filter(Boolean)
                            .join(' ') || undefined
                    }
                    className={cn(fieldClass, errors.ba_number && invalidClass)}
                />
                <p
                    id={id('ba_number-hint')}
                    className="text-foreground/70 text-xs"
                >
                    {t('grant_document.upload.ba_number_hint')}
                </p>
                <InputError
                    id={id('ba_number-error')}
                    className="text-xs"
                    message={errors.ba_number}
                />
            </Field>

            <Field>
                <Label htmlFor={id('document')}>
                    {t('grant_document.upload.document')}
                </Label>
                <input
                    id={id('document')}
                    type="file"
                    accept={acceptedExtensions
                        .map((extension) => `.${extension}`)
                        .join(',')}
                    onChange={(event) =>
                        setData('document', event.target.files?.[0] ?? null)
                    }
                    required
                    aria-invalid={errors.document ? true : undefined}
                    aria-describedby={
                        [
                            errors.document ? id('document-error') : null,
                            id('document-hint'),
                        ]
                            .filter(Boolean)
                            .join(' ') || undefined
                    }
                    className={cn(fieldClass, errors.document && invalidClass)}
                />
                <p
                    id={id('document-hint')}
                    className="text-foreground/70 text-xs"
                >
                    {t('grant_document.upload.document_hint', {
                        size: Math.max(1, Math.floor(maxKb / 1024)),
                    })}
                </p>
                <InputError
                    id={id('document-error')}
                    className="text-xs"
                    message={errors.document}
                />
            </Field>

            <p className="bg-surface text-foreground px-3 py-2.5 text-[13px]">
                {t('grant_document.upload.warning')}
            </p>

            <div className="flex justify-end" aria-live="polite">
                <Button
                    type="submit"
                    disabled={busy || !complete}
                    className="min-h-11 flex-1 disabled:opacity-45 sm:flex-none"
                >
                    {busy
                        ? t('grant_document.upload.submitting')
                        : t('grant_document.upload.submit')}
                </Button>
            </div>
        </form>
    );
}
