import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';

type Props = {
    href: string | null | undefined;
    children: ReactNode;
    className?: string;
};

/**
 * Tautan yang berdegradasi jadi teks biasa saat rute tujuannya belum ada
 * (`Route::has()`, pola sama {@see MenuBuilder} — checkpoint 2.11 SCR-B01).
 * Aktif sendiri begitu modul yang dituju terdaftar, tanpa perubahan kode di
 * sini.
 */
export function OptionalLink({ href, children, className }: Props) {
    if (!href) {
        return <span className={className}>{children}</span>;
    }

    return (
        <Link href={href} className={`${className ?? ''} hover:underline`}>
            {children}
        </Link>
    );
}
