import { Search } from 'lucide-react';
import type { FormEvent } from 'react';
import { Input } from '@/components/ui/input';
import { useTranslation } from '@/lib/translations';
import { cn } from '@/lib/utils';

type Props = {
    value: string;
    onChange: (value: string) => void;
    /**
     * Dipanggil saat tombol cari diketuk atau Enter ditekan. Tanpa ini
     * (pencarian langsung, daftar disaring saat mengetik) kaca pembesar hanya
     * hiasan: tombol yang tidak melakukan apa pun menyesatkan.
     */
    onSubmit?: () => void;
    /** Nama aksesibel kolom (tidak ada label terlihat; placeholder bukan label). */
    label: string;
    placeholder?: string;
    id?: string;
    maxLength?: number;
    /** Kelas pembungkus (lebar). Bawaan `w-full`. */
    className?: string;
};

/**
 * Kolom pencarian bersama (issue #192, R3): satu baris, tombol cari berupa
 * ikon kaca pembesar DI DALAM kolom. Tinggi 44px di ponsel dan tombolnya
 * 44x44px (FOUNDATION §9), 36px di desktop. Semua pencarian aplikasi memakai
 * komponen ini; perilaku tiap layar (kirim ke server, saring di klien,
 * debounce) tetap milik layarnya lewat `onChange` dan `onSubmit`.
 */
export function SearchField({
    value,
    onChange,
    onSubmit,
    label,
    placeholder,
    id,
    maxLength,
    className,
}: Props) {
    const t = useTranslation();

    const submit = (event: FormEvent) => {
        event.preventDefault();
        onSubmit?.();
    };

    return (
        <form
            role="search"
            onSubmit={submit}
            className={cn('relative min-w-0', className ?? 'w-full')}
        >
            <Input
                id={id}
                type="search"
                value={value}
                maxLength={maxLength}
                placeholder={placeholder}
                aria-label={label}
                onChange={(event) => onChange(event.target.value)}
                className="h-11 pr-11 md:h-9 md:pr-9 [&::-webkit-search-cancel-button]:appearance-none"
            />
            {onSubmit ? (
                <button
                    type="submit"
                    aria-label={t('search_field.submit')}
                    title={t('search_field.submit')}
                    className="hover:bg-ink/[0.07] absolute inset-y-0 right-0 flex size-11 items-center justify-center md:size-9"
                >
                    <Search aria-hidden="true" className="size-4" />
                </button>
            ) : (
                <Search
                    aria-hidden="true"
                    data-slot="search-field-icon"
                    className="text-foreground/70 pointer-events-none absolute top-1/2 right-3 size-4 -translate-y-1/2"
                />
            )}
        </form>
    );
}
