import { useId, useRef, useState } from 'react';
import type { ChangeEvent } from 'react';
import { compressImage } from '@/lib/compress-image';
import { useTranslation } from '@/lib/translations';
import { ActionFeedback } from './action-feedback';
import { portalPost } from './portal-http';
import { firstFieldError, useFieldErrorText } from './portal-messages';
import { Notice } from './portal-ui';
import { portalUrls } from './portal-urls';
import { usePortalAction } from './use-portal-action';

export type PortalPhoto = { id: string; url: string };

type Props = {
    kind: 'before' | 'after';
    assetNumber: string;
    photos: PortalPhoto[];
    max: number;
    canUpload: boolean;
    /** true pada baris selesai: foto hanya dilihat, tanpa kontrol tambah. */
    readOnly?: boolean;
};

/**
 * Satu bagian foto (sebelum atau sesudah) di SCR-H04 (checkpoint 6.8c, ADR-0013 butir 16-17). Tanpa hapus dan
 * tanpa ganti foto (isi-sekali). Pilihan berkas: `accept` JPEG/PNG/WebP, tanpa `capture` dan tanpa `multiple`
 * (satu foto per pilihan, DA-6.8c-9). Foto SELALU dikecilkan dan di-encode ulang ke JPEG di klien
 * (`alwaysReencode`, M-3), lalu dikirim multipart lewat `portalPost`. Tanpa pratinjau `blob:`/`data:` (CSP
 * portal, M-1): gambar kecil hanya foto tersimpan dari `url` server, dimuat malas.
 */
export function PortalPhotoField({
    kind,
    assetNumber,
    photos,
    max,
    canUpload,
    readOnly = false,
}: Props) {
    const t = useTranslation();
    const fieldErrorText = useFieldErrorText();
    const action = usePortalAction<unknown>();
    const [shrinking, setShrinking] = useState(false);
    const [saved, setSaved] = useState(false);
    const [broken, setBroken] = useState<ReadonlySet<string>>(new Set());
    const working = useRef(false);
    const limitId = useId();
    const inputId = useId();
    const heading =
        kind === 'before'
            ? t('photo.before_heading')
            : t('photo.after_heading');
    const photoError = firstFieldError(action.failure, 'photo');
    const busy = shrinking || action.pending;

    const pick = async (
        event: ChangeEvent<HTMLInputElement>,
    ): Promise<void> => {
        const file = event.target.files?.[0];
        event.target.value = '';

        if (file === undefined || working.current) {
            return;
        }

        working.current = true;
        setSaved(false);
        setShrinking(true);

        try {
            const prepared = await compressImage(file, {
                alwaysReencode: true,
            });
            const form = new FormData();
            form.append('kind', kind);
            form.append('photo', prepared, prepared.name);
            setShrinking(false);

            await action.run(
                (signal) =>
                    portalPost(portalUrls.photo(assetNumber), form, signal),
                { onSuccess: () => setSaved(true) },
            );
        } finally {
            setShrinking(false);
            working.current = false;
        }
    };

    return (
        <section
            aria-labelledby={`${inputId}-heading`}
            className="flex flex-col gap-2"
        >
            <h2
                id={`${inputId}-heading`}
                className="text-body flex items-baseline justify-between gap-2 font-semibold"
            >
                <span>{heading}</span>
                <span className="text-label font-normal text-neutral-700">
                    {t('photo.counter', { count: photos.length, max })}
                </span>
            </h2>

            {photos.length > 0 && (
                <ul className="flex flex-wrap gap-2">
                    {photos.map((photo, index) => (
                        <li key={photo.id} className="size-20">
                            {broken.has(photo.id) ? (
                                <span className="bg-surface text-label flex size-full items-center justify-center p-1 text-center text-neutral-700">
                                    {t('photo.unavailable')}
                                </span>
                            ) : (
                                <a
                                    href={photo.url}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    aria-label={t('photo.open', {
                                        number: index + 1,
                                    })}
                                >
                                    <img
                                        src={photo.url}
                                        alt={t('photo.alt', {
                                            number: index + 1,
                                        })}
                                        loading="lazy"
                                        className="size-20 object-cover"
                                        onError={() =>
                                            setBroken((current) =>
                                                new Set(current).add(photo.id),
                                            )
                                        }
                                    />
                                </a>
                            )}
                        </li>
                    ))}
                </ul>
            )}

            {readOnly ? null : canUpload ? (
                <label
                    htmlFor={inputId}
                    aria-disabled={busy ? 'true' : undefined}
                    className={
                        busy
                            ? 'inline-flex min-h-11 cursor-not-allowed items-center justify-center bg-neutral-200 px-4 font-semibold text-neutral-600'
                            : 'border-divider focus-within:ring-ring inline-flex min-h-11 cursor-pointer items-center justify-center border px-4 font-semibold focus-within:ring-2'
                    }
                >
                    {t('photo.add')}
                    <input
                        id={inputId}
                        type="file"
                        aria-disabled={busy ? 'true' : undefined}
                        accept="image/jpeg,image/png,image/webp"
                        className="sr-only"
                        onClick={(event) => {
                            if (busy) {
                                event.preventDefault();
                            }
                        }}
                        onChange={(event) => void pick(event)}
                    />
                </label>
            ) : (
                <>
                    <span
                        role="button"
                        tabIndex={0}
                        aria-disabled="true"
                        aria-describedby={limitId}
                        className="inline-flex min-h-11 cursor-not-allowed items-center justify-center bg-neutral-200 px-4 font-semibold text-neutral-600"
                    >
                        {t('photo.add')}
                    </span>
                    <p id={limitId} className="text-label text-neutral-700">
                        {t('reason.photo_limit', { max })}
                    </p>
                </>
            )}

            {shrinking && (
                <Notice>
                    <p>{t('photo.shrinking')}</p>
                </Notice>
            )}
            {action.pending && (
                <Notice>
                    <p>{t('photo.uploading')}</p>
                </Notice>
            )}
            {saved && !busy && action.failure === null && (
                <Notice>
                    <p>{t('photo.saved')}</p>
                </Notice>
            )}
            {photoError !== null && (
                <Notice role="alert">
                    <p>{fieldErrorText(photoError)}</p>
                </Notice>
            )}
            {photoError === null && (
                <ActionFeedback action={action} params={{ max }} />
            )}
        </section>
    );
}
