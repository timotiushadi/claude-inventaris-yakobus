import { TriangleAlert } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/**
 * Kelas bidang isian dialog Item Anak: sama dengan dialog Ubah Status.
 * Garis fokus global (`app.css`) tidak dihapus (FOUNDATION §9).
 */
export const fieldClass =
    'bg-surface border-divider text-foreground caret-primary focus-visible:border-primary min-h-11 w-full border px-2.5 py-1.5 text-sm';
export const invalidClass = 'border-destructive border-2';

/**
 * Kotak Error tingkat form (FOUNDATION §5 "Error (memblokir)") untuk galat
 * yang tidak punya bidang sendiri: periode kedaluwarsa, aset dipegang proses,
 * tipe tidak didukung. Satu-satunya pengumuman assertive di dialog.
 */
export function FormErrorBox({
    title,
    messages,
}: {
    title: string;
    messages: string[];
}) {
    if (messages.length === 0) {
        return null;
    }

    return (
        <div
            role="alert"
            className="border-accent-700 bg-accent-100 text-accent-800 dark:border-accent-500 dark:bg-accent-900 dark:text-accent-200 flex gap-2 border-2 px-3 py-2.5 text-[13px]"
        >
            <TriangleAlert
                aria-hidden="true"
                className="mt-0.5 size-4 shrink-0"
            />
            <div className="grid gap-1">
                <p className="font-extrabold">{title}</p>
                {messages.map((message) => (
                    <p key={message}>{message}</p>
                ))}
            </div>
        </div>
    );
}

/** Galat yang kuncinya bukan bidang formulir, tanpa pesan ganda. */
export function formLevelErrors(
    errors: Partial<Record<string, string>>,
    fieldKeys: readonly string[],
): string[] {
    return [
        ...new Set(
            Object.entries(errors)
                .filter(([key, message]) => message && !fieldKeys.includes(key))
                .map(([, message]) => message as string),
        ),
    ];
}

export function Field({
    children,
    className,
}: {
    children: ReactNode;
    className?: string;
}) {
    return <div className={cn('grid gap-2', className)}>{children}</div>;
}
