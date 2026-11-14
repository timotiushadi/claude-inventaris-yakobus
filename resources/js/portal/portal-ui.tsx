import { Link } from '@inertiajs/react';
import type { MouseEvent, ReactNode } from 'react';
import { cn } from '@/lib/utils';

/**
 * Elemen dasar layar Portal Vendor (checkpoint 6.8c): tombol dan tautan 44x44 px, aksi nonaktif beralasan
 * (`aria-disabled` + alasan terlihat lewat `aria-describedby`, bukan `disabled`), panel netral. Tanpa komponen
 * shadcn berbasis portal Radix (CSP portal, M-1, DA-6.8c-1) dan tanpa warna di luar empat ramp fondasi.
 */
const base =
    'inline-flex min-h-11 min-w-11 items-center justify-center gap-2 px-4 text-center font-semibold';

const variants = {
    primary: 'bg-primary text-primary-foreground',
    secondary: 'border-divider text-foreground border bg-background',
} as const;

const inactive = 'cursor-not-allowed bg-neutral-200 text-neutral-600';

export type ButtonVariant = keyof typeof variants;

export function ActionButton({
    children,
    onClick,
    variant = 'primary',
    inactive: isInactive = false,
    reasonId,
    type = 'button',
    className,
}: {
    children: ReactNode;
    onClick?: () => void;
    variant?: ButtonVariant;
    /** true: aksi tidak berjalan (sedang memproses atau terhalang); `reasonId` menunjuk alasan yang terlihat. */
    inactive?: boolean;
    reasonId?: string;
    type?: 'button' | 'submit';
    className?: string;
}) {
    return (
        <button
            type={type}
            aria-disabled={isInactive ? 'true' : undefined}
            aria-describedby={isInactive ? reasonId : undefined}
            className={cn(
                base,
                isInactive ? inactive : variants[variant],
                className,
            )}
            onClick={(event: MouseEvent<HTMLButtonElement>) => {
                if (isInactive) {
                    event.preventDefault();

                    return;
                }

                onClick?.();
            }}
        >
            {children}
        </button>
    );
}

export function LinkButton({
    href,
    children,
    variant = 'primary',
    className,
}: {
    href: string;
    children: ReactNode;
    variant?: ButtonVariant;
    className?: string;
}) {
    return (
        <Link href={href} className={cn(base, variants[variant], className)}>
            {children}
        </Link>
    );
}

/** Tautan teks dengan area sentuh 44 px. */
export function TextLink({
    href,
    children,
    className,
}: {
    href: string;
    children: ReactNode;
    className?: string;
}) {
    return (
        <Link
            href={href}
            className={cn(
                'text-foreground inline-flex min-h-11 items-center underline underline-offset-4',
                className,
            )}
        >
            {children}
        </Link>
    );
}

/** Panel penegas netral (FOUNDATION §5); galat memakai `role="alert"`. */
export function Notice({
    children,
    role = 'status',
    id,
}: {
    children: ReactNode;
    role?: 'status' | 'alert';
    id?: string;
}) {
    return (
        <div
            id={id}
            role={role}
            className="bg-surface text-foreground flex flex-col gap-2 px-3 py-2.5 text-[13px] break-words"
        >
            {children}
        </div>
    );
}
