import { useEffect, useRef, useState } from 'react';
import type { ChangeEvent } from 'react';
import { Field } from '@/components/assets/child-items/form-parts';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { compressImage } from '@/lib/compress-image';
import { useTranslation } from '@/lib/translations';

type Props = {
    /** Awalan id unik; turunan: `-input`, `-hint`, `-error`. */
    id: string;
    label: string;
    file: File | null;
    onChange: (file: File | null) => void;
    /** Dipanggil true saat kompresi berjalan dan false saat selesai; induk mengunci Simpan. */
    onCompressingChange: (compressing: boolean) => void;
    error?: string;
};

/**
 * Satu isian foto opsional untuk dialog Catat Pemeliharaan (6.3b, BR-49).
 * Berkas dikecilkan di peramban lewat {@see compressImage} (NFR-03) begitu
 * dipilih; selama itu tombol terkunci dan indikator "Mengecilkan foto"
 * diumumkan (`aria-live="polite"`), lalu pratinjau tampil dengan tombol Ganti
 * dan Hapus. TANPA atribut `capture`: pengguna ponsel boleh memilih kamera
 * atau galeri. Server tetap penegak jenis dan ukuran berkas (G-246).
 */
export function MaintenancePhotoField({
    id,
    label,
    file,
    onChange,
    onCompressingChange,
    error,
}: Props) {
    const t = useTranslation();
    const input = useRef<HTMLInputElement>(null);
    const active = useRef(true);
    const [compressing, setCompressing] = useState(false);
    const [preview, setPreview] = useState<string | null>(null);

    useEffect(() => {
        active.current = true;

        return () => {
            active.current = false;
        };
    }, []);

    // Pratinjau milik berkas yang sedang dipilih; dicabut saat berganti, dihapus, atau dilepas.
    useEffect(() => {
        if (file === null) {
            setPreview(null);

            return;
        }

        const url = URL.createObjectURL(file);
        setPreview(url);

        return () => URL.revokeObjectURL(url);
    }, [file]);

    const choose = async (event: ChangeEvent<HTMLInputElement>) => {
        const picked = event.target.files?.[0] ?? null;
        // Pilihan yang sama boleh dipilih ulang setelah dihapus.
        event.target.value = '';

        if (picked === null) {
            return;
        }

        setCompressing(true);
        onCompressingChange(true);

        try {
            const result = await compressImage(picked);

            if (active.current) {
                onChange(result);
            }
        } finally {
            if (active.current) {
                setCompressing(false);
            }

            onCompressingChange(false);
        }
    };

    const inputId = `${id}-input`;
    const hintId = `${id}-hint`;
    const errorId = `${id}-error`;
    // Dua isian foto punya tombol bernama sama ("Pilih foto"); nama tombol digabung dengan label isiannya
    // supaya pembaca layar dapat membedakan foto sebelum dari foto sesudah.
    const labelId = `${id}-label`;
    const chooseId = `${id}-choose`;
    const removeId = `${id}-remove`;

    return (
        <Field>
            <Label id={labelId} htmlFor={inputId}>
                {label}
            </Label>
            <input
                ref={input}
                id={inputId}
                type="file"
                accept="image/jpeg,image/png,image/webp"
                hidden
                onChange={choose}
            />

            <div className="flex flex-wrap items-center gap-3">
                {preview !== null && (
                    <img
                        src={preview}
                        alt={label}
                        className="size-20 object-cover"
                    />
                )}
                <div className="flex flex-wrap gap-2">
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        disabled={compressing}
                        id={chooseId}
                        aria-labelledby={`${labelId} ${chooseId}`}
                        aria-invalid={error ? true : undefined}
                        aria-describedby={
                            [error ? errorId : null, hintId]
                                .filter((value) => value !== null)
                                .join(' ') || undefined
                        }
                        onClick={() => input.current?.click()}
                        className="min-h-11 disabled:opacity-45"
                    >
                        {t(
                            file === null
                                ? 'maintenance_record.form.photo_choose'
                                : 'maintenance_record.form.photo_replace',
                        )}
                    </Button>
                    {file !== null && (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            disabled={compressing}
                            id={removeId}
                            aria-labelledby={`${labelId} ${removeId}`}
                            onClick={() => onChange(null)}
                            className="min-h-11 disabled:opacity-45"
                        >
                            {t('maintenance_record.form.photo_remove')}
                        </Button>
                    )}
                </div>
            </div>

            <p aria-live="polite" className="text-foreground text-xs">
                {compressing
                    ? t('maintenance_record.form.photo_compressing')
                    : ''}
            </p>
            <p id={hintId} className="text-foreground/70 text-xs">
                {t('maintenance_record.form.photo_hint')}
            </p>
            <InputError id={errorId} className="text-xs" message={error} />
        </Field>
    );
}
