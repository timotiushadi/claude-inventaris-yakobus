import type { ReactNode } from 'react';
import type { BreadcrumbItem } from '@/types/navigation';

export type AppLayoutProps = {
    children: ReactNode;
    breadcrumbs?: BreadcrumbItem[];
};

export type AppVariant = 'header' | 'sidebar';

export type FlashToast = {
    type: 'success' | 'info' | 'warning' | 'error';
    message: string;
};

export type AuthLayoutProps = {
    children?: ReactNode;
    name?: string;
    title?: string;
    description?: string;
};

/**
 * Kantong teks antarmuka yang dikirim HandleInertiaRequests dari lang/id/ui.php.
 * Bersarang sedalam berkas PHP-nya, jadi bentuknya rekursif (ADR-0010).
 */
export type Translations = {
    [key: string]: string | Translations;
};
